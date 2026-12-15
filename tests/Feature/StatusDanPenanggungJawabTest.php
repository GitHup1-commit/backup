<?php

namespace Tests\Feature;

use App\Models\AlokasiMak;
use App\Models\Mak;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\Referensi;
use App\Models\User;
use App\Support\Alur;
use App\Support\LabelStatus;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StatusDanPenanggungJawabTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $email): User
    {
        return User::where('Email_user', $email)->firstOrFail();
    }

    public function test_status_mengikuti_tahap_proses_dan_role(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);

        $lab = PengajuanSurat::where('Judul_surat', 'Pengadaan Laboratorium Komputer Terpadu')->firstOrFail();
        // Permohonan di PPBJ menampilkan tahap paket yang paling tertinggal, bukan sekadar "DIPROSES"
        $this->assertSame('PENGADAAN PPBJ', LabelStatus::pengajuan($lab, 'unit')[0]);

        $paketPp = Pengadaan::where('Id_pengajuan', $lab->Id_pengajuan)->where('Status_pengadaan', Alur::P_REVIEW_PP)->firstOrFail();
        $this->assertSame('PERLU REVIU', LabelStatus::paket($paketPp, 'pp')[0]);
        $this->assertSame('REVIU PP', LabelStatus::paket($paketPp, 'ppbj')[0]);
        $bayar = Pengadaan::where('Id_pengajuan', $lab->Id_pengajuan)->where('Status_pengadaan', Alur::P_PEMBAYARAN)->firstOrFail();
        $this->assertSame('PERLU DIBAYAR', LabelStatus::paket($bayar, 'keuangan')[0]);
        $this->assertSame('PEMBAYARAN', LabelStatus::paket($bayar, 'unit')[0]);

        $menunggu = PengajuanSurat::where('Status_surat', Alur::MENUNGGU)->where('No_surat', 'like', '%/DEMO/2026')->firstOrFail();
        $this->assertSame('PERLU TINJAUAN', LabelStatus::pengajuan($menunggu, 'wadir2')[0]);
        $this->assertSame('PERSETUJUAN AWAL', LabelStatus::pengajuan($menunggu, 'unit')[0]);
        $memo = PengajuanSurat::where('Status_surat', Alur::MENUNGGU_MEMO)->where('No_surat', 'like', '%/DEMO/2026')->firstOrFail();
        $this->assertSame('TUNGGU PPK', LabelStatus::pengajuan($memo, 'wadir2')[0]); // memo Wadir 2 sudah ada
        $this->assertSame('PERLU MEMO', LabelStatus::pengajuan($memo, 'ppk')[0]);

        // Pil tampil di tabel sesuai role yang login
        $this->actingAs($this->akun('uji.pp@example.test'))->get(route('pp.dashboard'))->assertOk()->assertSee('PERLU REVIU');
        $this->actingAs($this->akun('uji.keuangan@example.test'))->get(route('keuangan.dashboard'))->assertOk()->assertSee('PERLU DIBAYAR');
        $this->actingAs($this->akun('uji.userunit@example.test'))->get(route('unit.dashboard'))->assertOk()->assertSee('PENGADAAN PPBJ')->assertSee('MEMO MAK');

        // Panel login: 5 pengadaan terakhir (bukan draf) dengan posisinya
        \Illuminate\Support\Facades\Auth::logout();
        $res = $this->get(route('login'))->assertOk()->assertSee('Pengadaan Terbaru');
        $terakhir = PengajuanSurat::where('Status_surat', '<>', Alur::DRAFT)->orderByDesc('Id_pengajuan')->limit(5)->get();
        foreach ($terakhir as $p) {
            $res->assertSee($p->No_surat);
        }
        $this->assertSame(5, substr_count((string) $res->getContent(), '<li class="flex items-center gap-3 rounded-[10px] bg-white/10'));
    }

    public function test_filter_notifikasi_menyesuaikan_role(): void
    {
        $this->seed(DatabaseSeeder::class);
        $harapan = [
            'uji.userunit@example.test' => ['unit.notifikasi.index', ['Permohonan', 'Proses Pengadaan', 'Selesai &amp; Batal'], 'Reviu Dokumen'],
            'uji.ppbj@example.test' => ['ppbj.notifikasi.index', ['Permohonan', 'Reviu', 'Kontrak &amp; Barang', 'Pembayaran', 'Pengingat'], 'Proses Pengadaan'],
            'uji.pp@example.test' => ['pp.notifikasi.index', ['Reviu Dokumen'], 'Pembayaran'],
            'uji.keuangan@example.test' => ['keuangan.notifikasi.index', ['Pembayaran', 'Pengingat'], 'Reviu Dokumen'],
            'uji.perlengkapan@example.test' => ['penerimaan.notifikasi.index', ['Pengiriman Barang', 'Pengingat'], 'Pembayaran'],
        ];
        foreach ($harapan as $email => [$rute, $ada, $tidak]) {
            $res = $this->actingAs($this->akun($email))->get(route($rute))->assertOk()->assertSee('Belum Dibaca');
            foreach ($ada as $label) {
                $res->assertSee($label, false);
            }
            $res->assertDontSee('>' . "\n                " . $tidak, false)->assertDontSee('tab=approval', false);
        }

        // Topik ditentukan dari judul: notifikasi pembayaran masuk tab Pembayaran Keuangan, bukan tab lain
        $keu = $this->akun('uji.keuangan@example.test');
        \App\Support\Alur::notifikasi($keu->Id_user, 'Paket Pembayaran Disetujui', 'Uji topik pembayaran.');
        $this->actingAs($keu)->get(route('keuangan.notifikasi.index', ['tab' => 'pembayaran']))->assertSee('Uji topik pembayaran.');
        $this->actingAs($keu)->get(route('keuangan.notifikasi.index', ['tab' => 'pengingat']))->assertDontSee('Uji topik pembayaran.');
    }

    public function test_menu_permohonan_unit_membuka_formulir_buat_permohonan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $unit = $this->akun('uji.userunit@example.test');
        $this->actingAs($unit)->get(route('unit.dashboard'))->assertSee(route('unit.permohonan.create'), false);
        $this->actingAs($unit)->get(route('unit.permohonan.index', ['status' => 'selesai']))->assertRedirect(route('unit.dashboard', ['status' => 'selesai']));
    }

    public function test_penanggung_jawab_mengikuti_nominal_dan_dropdown_dari_master_data(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $ppbj = $this->akun('uji.ppbj@example.test');
        $pp = $this->akun('uji.pp@example.test');
        $ppk = $this->akun('uji.ppk2@example.test');

        $p = PengajuanSurat::create(['Id_user_pemohon' => $this->akun('uji.userunit@example.test')->Id_user, 'No_surat' => '950/PJ/2026', 'Judul_surat' => 'Uji Penanggung Jawab',
            'Tujuan_pengadaan' => '-', 'Asal_surat' => 'Unit', 'Tanggal_surat' => now()->toDateString(), 'Nominal_pengadaan' => '100000000', 'Status_surat' => Alur::DIPROSES_PPBJ, 'Versi_pengajuan' => 1]);
        $a = AlokasiMak::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_MAK' => Mak::value('Id_MAK'), 'Urutan_alokasi' => 1]);
        $paket = Pengadaan::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_alokasi' => $a->Id_alokasi, 'Id_MAK' => $a->Id_MAK, 'Jenis_pengadaan' => 'Barang',
            'Metode_pengadaan' => '', 'Nominal_anggaran' => 80000000, 'Status_pengadaan' => Alur::P_DRAFT, 'Versi_pengadaan' => 1, 'Dibuat_pada' => now()]);

        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $paket->Id_pengadaan))->assertOk()
            ->assertSee('Penanggung Jawab *')->assertSee('Penanggung Jawab Akhir (PPK)')->assertSee('PP — ' . $pp->Nama_lengkap);

        $isian = ['aksi' => 'kirim', 'metode_pengadaan' => 'Tender', 'vendor' => 'CV Uji', 'id_ppk' => $ppk->Id_user, 'dokumen_resmi' => [UploadedFile::fake()->create('d.pdf', 10, 'application/pdf')]];
        // Rp80 jt wajib PP: memilih PPK atau Pengadaan Langsung ditolak
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), ['penanggung_jawab' => 'ppk:' . $ppk->Id_user] + $isian)->assertSessionHasErrors('penanggung_jawab');
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), ['penanggung_jawab' => 'langsung'] + $isian)->assertSessionHasErrors('penanggung_jawab');
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), ['penanggung_jawab' => 'pp:' . $pp->Id_user] + $isian)->assertSessionHasNoErrors();
        $paket->refresh();
        $this->assertSame(Alur::P_REVIEW_PP, $paket->Status_pengadaan);
        $this->assertSame($pp->Id_user, $paket->penugasanPP->Id_user_pp);
        $this->assertSame($ppk->Id_user, $paket->penugasanPPK->Id_user_ppk);

        // Jalur Langsung (< Rp50 jt): tidak ada isian PPK terpisah dan dapat dikirim tanpa PPK
        $kecil = Pengadaan::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_alokasi' => $a->Id_alokasi, 'Id_MAK' => $a->Id_MAK, 'Jenis_pengadaan' => 'Barang',
            'Metode_pengadaan' => '', 'Nominal_anggaran' => 10000000, 'Status_pengadaan' => Alur::P_DRAFT, 'Versi_pengadaan' => 1, 'Dibuat_pada' => now()]);
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $kecil->Id_pengadaan))->assertOk()->assertDontSee('name="id_ppk"', false);
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $kecil->Id_pengadaan), ['penanggung_jawab' => 'langsung', 'aksi' => 'kirim', 'metode_pengadaan' => 'Pengadaan Langsung', 'vendor' => 'CV Kecil',
            'dokumen_resmi' => [UploadedFile::fake()->create('k.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(Alur::P_KONTRAK, $kecil->fresh()->Status_pengadaan);

        // Jalur PPK (> Rp200 jt): PPK dipilih lewat Penanggung Jawab saja
        $besar = Pengadaan::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_alokasi' => $a->Id_alokasi, 'Id_MAK' => $a->Id_MAK, 'Jenis_pengadaan' => 'Barang',
            'Metode_pengadaan' => '', 'Nominal_anggaran' => 250000000, 'Status_pengadaan' => Alur::P_DRAFT, 'Versi_pengadaan' => 1, 'Dibuat_pada' => now()]);
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $besar->Id_pengadaan))->assertOk()->assertDontSee('name="id_ppk"', false);
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $besar->Id_pengadaan), ['penanggung_jawab' => 'ppk:' . $ppk->Id_user, 'aksi' => 'kirim', 'metode_pengadaan' => 'Tender', 'vendor' => 'PT Besar',
            'dokumen_resmi' => [UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(Alur::P_REVIEW_PPK, $besar->fresh()->Status_pengadaan);
        $this->assertSame($ppk->Id_user, $besar->fresh()->penugasanPPK->Id_user_ppk);

        // Pilihan jenis dokumen kontrak dikelola di master data Referensi
        $this->assertContains('Jenis Dokumen Kontrak', Referensi::KATEGORI);
        Referensi::create(['Kategori' => 'Jenis Dokumen Kontrak', 'Nilai' => 'Surat Perintah Kerja Khusus', 'Aktif' => true]);
        $paket->update(['Status_pengadaan' => Alur::P_KONTRAK]);
        $this->actingAs($ppbj)->get(route('ppbj.kontrak.edit', $paket->Id_pengadaan))->assertOk()->assertSee('Surat Perintah Kerja Khusus');
        $this->actingAs($this->akun('uji.admin@example.test'))->get(route('admin.referensi.index'))->assertOk()->assertSee('Jenis Dokumen Pembayaran');
    }
}
