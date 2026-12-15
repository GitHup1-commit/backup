<?php

namespace Tests\Feature;

use App\Models\AlokasiMak;
use App\Models\DokumenFile;
use App\Models\LogAktivitas;
use App\Models\Mak;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\Reminder;
use App\Models\RiwayatApproval;
use App\Models\TerminPengadaan;
use App\Models\User;
use App\Support\Alur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Super Admin dapat menambah, mengubah, dan menghapus seluruh data transaksi langsung ke database,
 * dengan aturan yang mengikuti alur proses pengadaan.
 */
class AdminKelolaDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        $this->admin = User::where('Email_user', 'uji.admin@example.test')->firstOrFail();
    }

    private function akun(string $email): User
    {
        return User::where('Email_user', $email)->firstOrFail();
    }

    private function simpan(string $bagian, array $isian, ?int $id = null)
    {
        $res = $id === null
            ? $this->actingAs($this->admin)->post(route('admin.kelola.store', $bagian), $isian + ['_modal_admin' => '1'])
            : $this->actingAs($this->admin)->put(route('admin.kelola.update', [$bagian, $id]), $isian + ['_modal_admin' => '1']);

        $this->assertSame(302, $res->status(), "[{$bagian}] " . ($res->exception?->getMessage() ?? 'status ' . $res->status()));

        return $res;
    }

    public function test_admin_crud_seluruh_data_transaksi_terhubung_database(): void
    {
        $unit = $this->akun('uji.userunit@example.test');

        // Halaman transaksi punya tombol Tambah dan aksi ubah/hapus ke rute kelola
        foreach (\App\Support\Admin\KelolaData::BAGIAN as $bagian) {
            $this->actingAs($this->admin)->get(route("admin.{$bagian}.index"))->assertOk()
                ->assertSee(route('admin.kelola.store', $bagian), false);
        }

        // PENGAJUAN: tambah, nomor surat unik, ubah
        $isianPengajuan = [
            'no_surat' => '900/ADM/2026', 'tanggal' => now()->toDateString(), 'pemohon' => $unit->Id_user, 'asal' => '',
            'judul' => 'Pengadaan Printer', 'nominal' => '150.000.000', 'status' => Alur::DIPROSES_PPBJ, 'tujuan' => 'Kebutuhan administrasi.',
        ];
        $this->simpan('pengajuan', $isianPengajuan)->assertRedirect(route('admin.pengajuan.index'))->assertSessionHasNoErrors();
        $p = PengajuanSurat::where('No_surat', '900/ADM/2026')->firstOrFail();
        $this->assertSame(150000000, $p->nominalAngka());
        $this->assertNotSame('', $p->Asal_surat);
        $this->simpan('pengajuan', $isianPengajuan)->assertSessionHasErrors('no_surat');
        // Validasi gagal: modal dibuka kembali dengan isian lama
        $this->actingAs($this->admin)->get(route('admin.pengajuan.index'))->assertSee('data-isian-lama', false);
        $this->simpan('pengajuan', ['judul' => 'Pengadaan Printer Laser'] + $isianPengajuan, $p->Id_pengajuan)->assertSessionHasNoErrors();
        $this->assertSame('Pengadaan Printer Laser', $p->fresh()->Judul_surat);
        $this->actingAs($this->admin)->get(route('admin.pengajuan.index'))->assertSee('Pengadaan Printer Laser')->assertSee('Lacak');

        // PENGADAAN: alokasi menentukan permohonan & MAK; total paket tidak boleh melebihi nilai permohonan
        $mak = Mak::orderBy('Id_MAK')->firstOrFail();
        $alokasi = AlokasiMak::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_MAK' => $mak->Id_MAK, 'Urutan_alokasi' => 1]);
        $isianPaket = ['alokasi' => $alokasi->Id_alokasi, 'jenis' => 'Barang', 'nominal' => '100.000.000', 'status' => Alur::P_PENGIRIMAN];
        $this->simpan('pengadaan', $isianPaket)->assertSessionHasNoErrors();
        $paket = Pengadaan::where('Id_alokasi', $alokasi->Id_alokasi)->firstOrFail();
        $this->assertSame($mak->Id_MAK, (int) $paket->Id_MAK);
        $this->simpan('pengadaan', ['nominal' => '60.000.000'] + $isianPaket)->assertSessionHasErrors('nominal');
        $this->simpan('pengadaan', ['vendor' => 'PT Admin', 'nomor_kontrak' => 'KTR/ADM/1', 'ppk' => $this->akun('uji.ppk2@example.test')->Id_user] + $isianPaket, $paket->Id_pengadaan)->assertSessionHasNoErrors();
        $this->assertSame('Kontrak Terbit', $paket->fresh()->Status_kontrak);
        $this->assertSame('PT Admin', $paket->fresh()->Vendor);

        // DOKUMEN: unggah, ganti berkas (berkas lama terhapus), paket harus milik permohonan
        $this->simpan('dokumen', ['pengajuan' => $p->Id_pengajuan, 'pengadaan' => $paket->Id_pengadaan, 'kategori' => 'Kwitansi', 'tanggal' => now()->toDateString(),
            'berkas' => UploadedFile::fake()->create('kwitansi.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        $dok = DokumenFile::where('Kategori_dokumen', 'Kwitansi')->firstOrFail();
        Storage::disk('public')->assertExists($dok->File_path);
        $lama = $dok->File_path;
        $this->simpan('dokumen', ['pengajuan' => $p->Id_pengajuan, 'kategori' => 'Kwitansi', 'tanggal' => now()->toDateString(),
            'berkas' => UploadedFile::fake()->create('kwitansi-revisi.pdf', 50, 'application/pdf')], $dok->Id_dokumen)->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($lama);
        $this->assertSame('kwitansi-revisi.pdf', basename($dok->fresh()->File_path));
        $lain = PengajuanSurat::where('Id_pengajuan', '!=', $p->Id_pengajuan)->value('Id_pengajuan');
        if ($lain) {
            $this->simpan('dokumen', ['pengajuan' => $lain, 'pengadaan' => $paket->Id_pengadaan, 'kategori' => 'KAK', 'tanggal' => now()->toDateString(),
                'berkas' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')])->assertSessionHasErrors('pengadaan');
        }

        // APPROVAL
        $this->simpan('approval', ['pengajuan' => $p->Id_pengajuan, 'tahapan' => 'Wadir 2', 'keputusan' => 'Disetujui', 'tanggal' => now()->toDateString(),
            'approver' => $this->akun('uji.wadir2@example.test')->Id_user, 'uploader' => $unit->Id_user, 'catatan' => 'Dicatat Admin'])->assertSessionHasNoErrors();
        $approval = RiwayatApproval::where('Catatan', 'Dicatat Admin')->firstOrFail();
        $this->assertSame(1, (int) $approval->Versi_pengajuan);

        // REMINDER: tanggal H-2 otomatis
        $this->simpan('reminder', ['pengadaan' => $paket->Id_pengadaan, 'jenis' => 'Pengiriman', 'tanggal' => now()->addDays(10)->toDateString(), 'status' => 'Terjadwal'])->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(8)->toDateString(), Reminder::where('Id_pengadaan', $paket->Id_pengadaan)->firstOrFail()->Tanggal_alarm_H2->toDateString());
        $this->simpan('reminder', ['pengadaan' => $paket->Id_pengadaan, 'jenis' => 'Pembayaran', 'tanggal' => now()->addDays(10)->toDateString(), 'status' => 'Terjadwal'])->assertSessionHasErrors('termin');

        // PENERIMAAN: mengikuti alur, paket "Menunggu Pengiriman" maju ke "Barang Diterima"; tanggal tidak boleh di masa depan
        $isianTerima = ['pengadaan' => $paket->Id_pengadaan, 'tanggal' => now()->toDateString(), 'petugas' => $this->akun('uji.perlengkapan@example.test')->Id_user,
            'nama_penerima' => 'Gudang', 'status' => 'Diterima'];
        $this->simpan('penerimaan', ['tanggal' => now()->addDay()->toDateString()] + $isianTerima)->assertSessionHasErrors('tanggal');
        $this->simpan('penerimaan', $isianTerima)->assertSessionHasNoErrors();
        $this->assertSame(Alur::P_DITERIMA, $paket->fresh()->Status_pengadaan);

        // PEMBAYARAN: terikat jadwal termin, satu pembayaran per termin
        $isianBayar = ['pengadaan' => $paket->Id_pengadaan, 'termin' => 1, 'nominal' => '100.000.000', 'status' => 'Menunggu Pembayaran'];
        $this->simpan('pembayaran', $isianBayar)->assertSessionHasErrors('termin');
        TerminPengadaan::create(['Id_pengadaan' => $paket->Id_pengadaan, 'Termin_ke' => 1, 'Nominal_termin' => 100000000]);
        $this->simpan('pembayaran', $isianBayar)->assertSessionHasNoErrors();
        $this->simpan('pembayaran', $isianBayar)->assertSessionHasErrors('termin');
        $bayar = Pembayaran::where('Id_pengadaan', $paket->Id_pengadaan)->firstOrFail();
        $this->simpan('pembayaran', ['status' => 'Lunas', 'bruto' => '100.000.000', 'neto' => '90.000.000'] + $isianBayar, $bayar->Id_pembayaran)->assertSessionHasNoErrors();
        $this->assertSame('Lunas', $bayar->fresh()->Status_bayar);
        $this->assertNotNull($bayar->fresh()->Tanggal_bayar);
        $this->assertSame(90000000, (int) $bayar->fresh()->Neto);

        // NOTIFIKASI: kirim ke pengguna, tandai dibaca
        $this->simpan('notifikasi', ['penerima' => $unit->Id_user, 'kategori' => 'Informasi', 'judul' => 'Info Admin', 'dibaca' => 'Belum dibaca', 'pesan' => 'Halo.'])->assertSessionHasNoErrors();
        $notif = Notifikasi::where('Judul', 'Info Admin')->firstOrFail();
        $this->simpan('notifikasi', ['penerima' => $unit->Id_user, 'kategori' => 'Informasi', 'judul' => 'Info Admin', 'dibaca' => 'Dibaca', 'pesan' => 'Halo.'], $notif->Id_notifikasi)->assertSessionHasNoErrors();
        $this->assertNotNull($notif->fresh()->Dibaca_pada);
        $this->actingAs($this->admin)->delete(route('admin.kelola.destroy', ['notifikasi', $notif->Id_notifikasi]))->assertSessionHasNoErrors();
        $this->assertNull(Notifikasi::find($notif->Id_notifikasi));

        // Semua perubahan tercatat di Audit Log
        $this->assertGreaterThanOrEqual(10, LogAktivitas::where('Modul', 'Admin')->count());

        // Pengguna yang sudah tercatat dalam proses tidak bisa dihapus (cukup dinonaktifkan)
        $this->actingAs($this->admin)->delete(route('admin.pengguna.destroy', $unit->Id_user))->assertSessionHasErrors('pengguna');
        $this->assertNotNull(User::find($unit->Id_user));

        // HAPUS PENGAJUAN: seluruh data turunannya ikut terhapus, termasuk berkas
        $path = $dok->fresh()->File_path;
        $this->actingAs($this->admin)->delete(route('admin.kelola.destroy', ['pengajuan', $p->Id_pengajuan]))->assertSessionHasNoErrors();
        $this->assertNull(PengajuanSurat::find($p->Id_pengajuan));
        $this->assertSame(0, Pengadaan::where('Id_pengajuan', $p->Id_pengajuan)->count());
        $this->assertSame(0, AlokasiMak::where('Id_pengajuan', $p->Id_pengajuan)->count());
        $this->assertSame(0, Pembayaran::where('Id_pengadaan', $paket->Id_pengadaan)->count());
        $this->assertSame(0, PenerimaanBarang::where('Id_pengadaan', $paket->Id_pengadaan)->count());
        $this->assertSame(0, RiwayatApproval::where('Id_pengajuan', $p->Id_pengajuan)->count());
        Storage::disk('public')->assertMissing($path);
    }

    public function test_admin_kelola_alokasi_mak_dan_jadwal_termin(): void
    {
        $unit = $this->akun('uji.userunit@example.test');
        $this->simpan('pengajuan', ['no_surat' => '901/ADM/2026', 'tanggal' => now()->toDateString(), 'pemohon' => $unit->Id_user,
            'judul' => 'Pengadaan Proyektor', 'nominal' => '100.000.000', 'status' => Alur::DIPROSES_PPBJ, 'tujuan' => 'Ruang kelas.'])->assertSessionHasNoErrors();
        $p = PengajuanSurat::where('No_surat', '901/ADM/2026')->firstOrFail();
        [$mak1, $mak2] = Mak::orderBy('Id_MAK')->take(2)->pluck('Id_MAK')->all();

        // ALOKASI: tambah dua MAK, MAK ganda ditolak, urutan otomatis
        $this->simpan('alokasi', ['pengajuan' => $p->Id_pengajuan, 'mak' => $mak1])->assertSessionHasNoErrors();
        $this->simpan('alokasi', ['pengajuan' => $p->Id_pengajuan, 'mak' => $mak1])->assertSessionHasErrors('mak');
        $this->simpan('alokasi', ['pengajuan' => $p->Id_pengajuan, 'mak' => $mak2])->assertSessionHasNoErrors();
        [$a1, $a2] = AlokasiMak::where('Id_pengajuan', $p->Id_pengajuan)->orderBy('Urutan_alokasi')->get()->all();
        $this->assertSame([1, 2], [$a1->Urutan_alokasi, $a2->Urutan_alokasi]);
        $this->actingAs($this->admin)->get(route('admin.alokasi.index'))->assertOk()->assertSee('901/ADM/2026')->assertSee('Belum Dipaketkan');

        // TERMIN: paket 100 jt di MAK 1; total termin tidak boleh melebihi nilai paket; jatuh tempo membuat pengingat H-2
        $this->simpan('pengadaan', ['alokasi' => $a1->Id_alokasi, 'jenis' => 'Barang', 'nominal' => '100.000.000', 'status' => Alur::P_PEMBAYARAN])->assertSessionHasNoErrors();
        $paket = Pengadaan::where('Id_alokasi', $a1->Id_alokasi)->firstOrFail();
        $this->simpan('termin', ['pengadaan' => $paket->Id_pengadaan, 'termin' => 1, 'nominal' => '120.000.000', 'jatuh_tempo' => now()->addDays(5)->toDateString()])->assertSessionHasErrors('nominal');
        $this->simpan('termin', ['pengadaan' => $paket->Id_pengadaan, 'termin' => 1, 'nominal' => '100.000.000', 'jatuh_tempo' => now()->addDays(5)->toDateString()])->assertSessionHasNoErrors();
        $termin = TerminPengadaan::where('Id_pengadaan', $paket->Id_pengadaan)->firstOrFail();
        $pengingat = Reminder::where('Id_pengadaan', $paket->Id_pengadaan)->where('Jenis_termin', 'Pembayaran')->where('Termin_ke', 1)->firstOrFail();
        $this->assertSame(now()->addDays(3)->toDateString(), $pengingat->Tanggal_alarm_H2->toDateString());
        $this->simpan('termin', ['pengadaan' => $paket->Id_pengadaan, 'termin' => 1, 'nominal' => '100.000.000', 'jatuh_tempo' => now()->addDays(9)->toDateString()], $termin->Id_termin_pengadaan)->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(9)->toDateString(), $pengingat->fresh()->Tanggal_pengiriman->toDateString());
        $this->actingAs($this->admin)->get(route('admin.termin.index'))->assertOk()->assertSee('Termin 1')->assertSee('Belum Ditagih');

        // Termin yang sudah dibayar tidak bisa dihapus; alokasi yang sudah berpaket tidak bisa dihapus
        $this->simpan('pembayaran', ['pengadaan' => $paket->Id_pengadaan, 'termin' => 1, 'nominal' => '100.000.000', 'status' => 'Lunas'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->delete(route('admin.kelola.destroy', ['termin', $termin->Id_termin_pengadaan]))->assertSessionHasErrors('hapus');
        $this->actingAs($this->admin)->delete(route('admin.kelola.destroy', ['alokasi', $a1->Id_alokasi]))->assertSessionHasErrors('hapus');

        // Paket selesai tetapi MAK kedua belum berpaket: anggaran Rp100 jt sudah habis -> permohonan tetap selesai
        $paket->update(['Status_pengadaan' => Alur::P_SELESAI]);
        Alur::periksaPengajuanSelesai($p->fresh());
        $this->assertSame(Alur::SELESAI, $p->fresh()->Status_surat);

        // Hapus alokasi tanpa paket
        $this->actingAs($this->admin)->delete(route('admin.kelola.destroy', ['alokasi', $a2->Id_alokasi]))->assertSessionHasNoErrors();
        $this->assertNull(AlokasiMak::find($a2->Id_alokasi));
    }

    public function test_ppbj_menandai_mak_tidak_dipakai_agar_permohonan_bisa_selesai(): void
    {
        $unit = $this->akun('uji.userunit@example.test');
        $ppbj = $this->akun('uji.ppbj@example.test');
        $this->simpan('pengajuan', ['no_surat' => '902/ADM/2026', 'tanggal' => now()->toDateString(), 'pemohon' => $unit->Id_user,
            'judul' => 'Pengadaan Meja', 'nominal' => '100.000.000', 'status' => Alur::DIPROSES_PPBJ, 'tujuan' => 'Ruang dosen.'])->assertSessionHasNoErrors();
        $p = PengajuanSurat::where('No_surat', '902/ADM/2026')->firstOrFail();
        [$mak1, $mak2] = Mak::orderBy('Id_MAK')->take(2)->pluck('Id_MAK')->all();
        $a1 = AlokasiMak::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_MAK' => $mak1, 'Urutan_alokasi' => 1]);
        $a2 = AlokasiMak::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_MAK' => $mak2, 'Urutan_alokasi' => 2]);
        // Paket hanya Rp60 jt (masih sisa) dan sudah selesai -> MAK 2 tanpa paket menahan status selesai
        Pengadaan::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_alokasi' => $a1->Id_alokasi, 'Id_MAK' => $mak1, 'Jenis_pengadaan' => 'Barang',
            'Metode_pengadaan' => 'Pengadaan Langsung', 'Nominal_anggaran' => 60000000, 'Status_pengadaan' => Alur::P_SELESAI, 'Versi_pengadaan' => 1, 'Dibuat_pada' => now()]);
        Alur::periksaPengajuanSelesai($p->fresh());
        $this->assertSame(Alur::DIPROSES_PPBJ, $p->fresh()->Status_surat);

        $this->actingAs($ppbj)->get(route('ppbj.paket.split', $a2->Id_alokasi))->assertOk()->assertSee('Tandai Tidak Dipakai');
        $this->actingAs($ppbj)->post(route('ppbj.paket.tidak-dipakai', $a2->Id_alokasi), [])->assertSessionHasErrors('catatan_alokasi');
        $this->actingAs($ppbj)->post(route('ppbj.paket.tidak-dipakai', $a2->Id_alokasi), ['catatan_alokasi' => 'Cukup di MAK pertama.'])->assertRedirect(route('ppbj.pengadaan.index'));
        $this->assertTrue($a2->fresh()->tidakDipakai());
        $this->assertSame(Alur::SELESAI, $p->fresh()->Status_surat);
        // Paket baru di MAK yang tidak dipakai ditolak
        $this->actingAs($ppbj)->post(route('ppbj.paket.store'), ['id_alokasi' => $a2->Id_alokasi, 'jenis_pengadaan' => 'Barang', 'nominal' => '1.000.000'])->assertSessionHasErrors();
    }

    public function test_pengguna_baru_tanpa_riwayat_dapat_dihapus(): void
    {
        $baru = User::factory()->create(['Email_user' => 'hapus.saya@example.test']);
        $this->actingAs($this->admin)->delete(route('admin.pengguna.destroy', $baru->Id_user))->assertSessionHasNoErrors();
        $this->assertNull(User::find($baru->Id_user));
    }
}
