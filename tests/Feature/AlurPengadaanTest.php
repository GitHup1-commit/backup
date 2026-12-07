<?php

namespace Tests\Feature;

use App\Models\Mak;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\Reminder;
use App\Models\User;
use App\Support\Alur;
use App\Support\Pengingat;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji alur lengkap SIMPATIK-PBJ (FR-01 s.d. FR-30) dari pengajuan unit hingga pembayaran selesai.
 */
class AlurPengadaanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
    }

    private function akun(string $email): User
    {
        return User::where('Email_user', $email)->firstOrFail();
    }

    private function pdf(string $nama = 'dokumen.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nama, 120, 'application/pdf');
    }

    private function ttd(): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return 'data:image/png;base64,' . base64_encode($png . str_repeat("\0", 120));
    }

    private function ajukan(string $nomor = '001/UJI/PBJ/2026', string $nominal = '300.000.000'): PengajuanSurat
    {
        $this->actingAs($this->akun('uji.userunit@example.test'))
            ->post(route('unit.permohonan.store'), [
                'aksi' => 'kirim',
                'nomor_surat' => $nomor,
                'judul_pengadaan' => 'Pengadaan Komputer Lab',
                'asal_unit' => 'Jurusan Teknik Informatika dan Komputer',
                'alasan_kebutuhan' => 'Peremajaan komputer laboratorium.',
                'nilai_anggaran' => $nominal,
                'rab' => $this->pdf('rab.pdf'),
                'kak' => $this->pdf('kak.pdf'),
                'spesifikasi' => $this->pdf('spek.pdf'),
            ])->assertRedirect();

        return PengajuanSurat::where('No_surat', $nomor)->firstOrFail();
    }

    /** Kunjungi seluruh halaman GET untuk semua role dan pastikan tidak ada galat server (render view pada setiap keadaan). */
    private function kunjungiSemuaHalaman(string $tahap): void
    {
        $idPengajuan = PengajuanSurat::max('Id_pengajuan');
        $idPaket = Pengadaan::max('Id_pengadaan');
        $idBayar = Pembayaran::max('Id_pembayaran');

        $halaman = [
            'uji.userunit@example.test' => ['unit.dashboard', 'unit.permohonan.index', 'unit.permohonan.create', 'unit.tracking.index', 'unit.dokumen.index', 'unit.notifikasi.index', 'unit.profil.show',
                ['unit.permohonan.show', $idPengajuan], ['unit.tracking.index', $idPengajuan]],
            'uji.wadir2@example.test' => ['wadir2.dashboard', 'wadir2.mak.index', 'wadir2.pembayaran.index', 'wadir2.notifikasi.index', 'wadir2.profil.show',
                ['wadir2.permohonan.show', $idPengajuan], ['wadir2.mak.show', $idPengajuan], ['wadir2.pembayaran.show', $idPaket]],
            'uji.ppk2@example.test' => ['ppk.dashboard', 'ppk.mak.index', 'ppk.pengadaan.index', 'ppk.pembayaran.index', 'ppk.tracking.index', 'ppk.notifikasi.index', 'ppk.profil.show',
                ['ppk.permohonan.show', $idPengajuan], ['ppk.mak.show', $idPengajuan], ['ppk.pengadaan.show', $idPaket], ['ppk.pembayaran.show', $idPaket], ['ppk.tracking.show', $idPengajuan]],
            'uji.perencanaan@example.test' => ['perencanaan.dashboard', 'perencanaan.notifikasi.index', 'perencanaan.profil.show',
                ['perencanaan.permohonan.show', $idPengajuan], ['perencanaan.split-mak.show', $idPengajuan]],
            'uji.ppbj@example.test' => ['ppbj.dashboard', 'ppbj.kontrak.index', 'ppbj.pembayaran.index', 'ppbj.notifikasi.index', 'ppbj.profil.show',
                ['ppbj.pengadaan.show', $idPaket], ['ppbj.permohonan.show', $idPaket], ['ppbj.kontrak.show', $idPaket], ['ppbj.kontrak.edit', $idPaket], ['ppbj.kontrak.penerimaan', $idPaket], ['ppbj.pembayaran.show', $idPaket]],
            'uji.pp@example.test' => ['pp.dashboard', 'pp.notifikasi.index', 'pp.profil.show', ['pp.pengadaan.show', $idPaket]],
            'uji.perlengkapan@example.test' => ['penerimaan.dashboard', 'penerimaan.notifikasi.index', 'penerimaan.profil.show', ['penerimaan.dokumentasi.show', $idPaket]],
            'uji.keuangan@example.test' => ['keuangan.dashboard', 'keuangan.notifikasi.index', 'keuangan.profil.show', ['keuangan.pembayaran.show', $idBayar]],
            'uji.admin@example.test' => array_merge(['admin.dashboard', 'admin.pengguna.index', 'admin.pengguna.create', ['admin.dashboard.show', $idPengajuan]],
                array_map(fn ($b) => 'admin.' . $b . '.index', array_diff(\App\Support\Admin\DataAdmin::BAGIAN, ['pengguna']))),
        ];

        foreach ($halaman as $email => $daftar) {
            $user = $this->akun($email);
            foreach ($daftar as $h) {
                [$nama, $param] = is_array($h) ? $h : [$h, null];
                if (is_array($h) && $param === null) {
                    continue;
                }
                $res = $this->actingAs($user)->get(route($nama, $param ?? []));
                $this->assertLessThan(500, $res->getStatusCode(), "[{$tahap}] {$nama}(" . json_encode($param) . ") sebagai {$email}: " . substr((string) ($res->exception?->getMessage() ?? ''), 0, 400));
                if ($res->getStatusCode() === 200) {
                    // Halaman tidak boleh "putih": layout harus utuh sampai </html>
                    $this->assertStringContainsString('</html>', (string) $res->getContent(), "[{$tahap}] {$nama} tampil kosong/terpotong");
                }
            }
        }

        if ($idPengajuan) {
            foreach (range(1, 10) as $nomor) {
                $res = $this->actingAs($this->akun('uji.ppk@example.test'))->get(route('ppk.tracking.tahap', [$idPengajuan, $nomor]));
                $this->assertLessThan(500, $res->getStatusCode(), "[{$tahap}] tahap {$nomor}: " . substr((string) ($res->exception?->getMessage() ?? ''), 0, 400));
                $res = $this->actingAs($this->akun('uji.admin@example.test'))->get(route('admin.dashboard.tahap', [$idPengajuan, $nomor]));
                $this->assertLessThan(500, $res->getStatusCode(), "[{$tahap}] admin tahap {$nomor}: " . substr((string) ($res->exception?->getMessage() ?? ''), 0, 400));
            }
        }
    }

    private function setujuiAwal(PengajuanSurat $p): void
    {
        foreach (['wadir2' => 'uji.wadir2@example.test', 'ppk' => 'uji.ppk@example.test'] as $prefix => $email) {
            $this->actingAs($this->akun($email))
                ->post(route($prefix . '.permohonan.keputusan', $p->Id_pengajuan), ['permohonan_id' => $p->Id_pengajuan, 'keputusan' => 'setuju'])
                ->assertRedirect(route($prefix . '.dashboard'));
        }
    }

    public function test_login_mengarahkan_ke_dashboard_role_dan_akun_nonaktif_ditolak(): void
    {
        $this->post(route('login.store'), ['email' => 'uji.ppbj@example.test', 'password' => 'PPBJ_Uji2026!'])
            ->assertRedirect(route('ppbj.dashboard'));
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->akun('uji.pp@example.test')->update(['Status_user' => 'Nonaktif']);
        $this->post(route('login.store'), ['email' => 'uji.pp@example.test', 'password' => 'PP_Uji2026!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_alur_lengkap_dari_pengajuan_sampai_pembayaran_selesai(): void
    {
        // 1. Unit mengajukan; Wadir 2 & PPK mendapat notifikasi
        $pengajuan = $this->ajukan();
        $this->assertSame(Alur::MENUNGGU, $pengajuan->Status_surat);
        $this->kunjungiSemuaHalaman('menunggu');
        $this->assertTrue(Notifikasi::where('Id_user', $this->akun('uji.wadir2@example.test')->Id_user)->exists());

        // 2. Persetujuan paralel: satu pihak belum cukup
        $this->actingAs($this->akun('uji.wadir2@example.test'))
            ->post(route('wadir2.permohonan.keputusan', $pengajuan->Id_pengajuan), ['permohonan_id' => $pengajuan->Id_pengajuan, 'keputusan' => 'setuju']);
        $this->assertSame(Alur::MENUNGGU, $pengajuan->fresh()->Status_surat);
        $this->actingAs($this->akun('uji.ppk@example.test'))
            ->post(route('ppk.permohonan.keputusan', $pengajuan->Id_pengajuan), ['permohonan_id' => $pengajuan->Id_pengajuan, 'keputusan' => 'setuju']);
        $this->assertSame(Alur::DISETUJUI_AWAL, $pengajuan->fresh()->Status_surat);
        $this->kunjungiSemuaHalaman('disetujui-awal');

        // 3. Perencanaan split MAK (2 jenis anggaran) lalu menetapkan
        $perencanaan = $this->akun('uji.perencanaan@example.test');
        [$mak1, $mak2] = Mak::orderBy('Id_MAK')->take(2)->pluck('Id_MAK')->all();
        $this->actingAs($perencanaan)->get(route('perencanaan.split-mak.show', $pengajuan->Id_pengajuan))->assertOk();
        $this->actingAs($perencanaan)->post(route('perencanaan.split-mak.store', $pengajuan->Id_pengajuan), [
            'nominal' => ['250.000.000', '50.000.000'],
            'mak_alokasi' => [$mak1, $mak2],
        ])->assertRedirect();
        $this->actingAs($perencanaan)->post(route('perencanaan.permohonan.keputusan', $pengajuan->Id_pengajuan), [
            'permohonan_id' => $pengajuan->Id_pengajuan, 'keputusan' => 'setuju',
        ])->assertRedirect();
        $this->assertSame(Alur::MENUNGGU_MEMO, $pengajuan->fresh()->Status_surat);
        $this->kunjungiSemuaHalaman('menunggu-memo');

        // 4. Memo Wadir 2 & PPK -> otomatis diteruskan ke PPBJ (FR-15)
        foreach (['wadir2' => 'uji.wadir2@example.test', 'ppk' => 'uji.ppk@example.test'] as $prefix => $email) {
            $this->actingAs($this->akun($email))->get(route($prefix . '.mak.show', $pengajuan->Id_pengajuan))->assertOk()->assertSee('Terbitkan Memo');
            $this->actingAs($this->akun($email))->post(route($prefix . '.mak.memo', $pengajuan->Id_pengajuan), [
                'memo_persetujuan' => $this->pdf('memo.pdf'),
            ])->assertRedirect();
        }
        $this->assertSame(Alur::DIPROSES_PPBJ, $pengajuan->fresh()->Status_surat);

        // 5. PPBJ membentuk paket dari alokasi pertama (FR-16), lalu metode + PP/PPK (FR-17)
        $ppbj = $this->akun('uji.ppbj@example.test');
        $this->actingAs($ppbj)->get(route('ppbj.dashboard'))->assertOk()->assertSee($pengajuan->No_surat);
        $alokasi = $pengajuan->alokasiMak()->orderBy('Urutan_alokasi')->get();
        $this->actingAs($ppbj)->post(route('ppbj.paket.store'), [
            'id_alokasi' => $alokasi[0]->Id_alokasi, 'jenis_pengadaan' => 'Barang', 'nominal' => '250.000.000',
        ])->assertRedirect();
        $paket = Pengadaan::where('Id_alokasi', $alokasi[0]->Id_alokasi)->firstOrFail();
        $this->assertSame(Alur::P_DRAFT, $paket->Status_pengadaan);
        $this->kunjungiSemuaHalaman('paket-draf');

        $pp = $this->akun('uji.pp@example.test');
        $ppk = $this->akun('uji.ppk2@example.test');
        // Routing otomatis: > Rp200 jt -> Direviu PPK
        $isianPaket = [
            'aksi' => 'kirim', 'jenis_pengadaan' => 'Barang',
            'anggaran_akhir' => '240.000.000', 'vendor' => 'PT Uji Sejahtera', 'id_ppk' => $ppk->Id_user, 'id_pp' => $pp->Id_user,
            'dokumen_resmi' => $this->pdf('dokumen-resmi.pdf'),
        ];
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), $isianPaket)->assertRedirect(route('ppbj.dashboard'));
        $this->assertSame(Alur::P_REVIEW_PPK, $paket->fresh()->Status_pengadaan);
        $this->assertFalse(\App\Models\PenugasanPP::where('Id_pengadaan', $paket->Id_pengadaan)->exists(), 'PP tidak dipakai untuk nilai > Rp200 juta');
        $this->assertSame('Tender', $paket->fresh()->Metode_pengadaan);
        // Nama file asli tetap utuh
        $this->assertSame('dokumen-resmi.pdf', basename(\App\Models\DokumenFile::where('Id_pengadaan', $paket->Id_pengadaan)->latest('Id_dokumen')->value('File_path')));
        $this->assertSame('Langsung', \App\Support\MetodePengadaan::routing(49_999_999));
        $this->assertSame('PP', \App\Support\MetodePengadaan::routing(50_000_000));
        $this->assertSame('PP', \App\Support\MetodePengadaan::routing(200_000_000));
        $this->assertSame('PPK', \App\Support\MetodePengadaan::routing(200_000_001));
        $this->assertSame('Seleksi', \App\Support\MetodePengadaan::tentukan(150_000_000, 'Jasa Konsultansi'));
        $this->kunjungiSemuaHalaman('review-ppk');

        // 6. PPK (bukan yang ditugaskan tidak bisa) mengembalikan -> PPBJ menurunkan nilai ke Rp190 jt -> routing PP
        $this->actingAs($this->akun('uji.ppk@example.test'))->get(route('ppk.pengadaan.show', $paket->Id_pengadaan))->assertNotFound();
        $this->actingAs($ppk)->post(route('ppk.pengadaan.kembalikan', $paket->Id_pengadaan), ['catatan_perbaikan' => 'Lengkapi garansi.'])->assertRedirect();
        $this->assertSame(Alur::P_REVISI, $paket->fresh()->Status_pengadaan);
        $this->kunjungiSemuaHalaman('revisi-paket');
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $paket->Id_pengadaan))->assertOk()->assertSee('Lengkapi garansi.')->assertSee('Routing Pengadaan');

        unset($isianPaket['dokumen_resmi']);
        $isianPaket['anggaran_akhir'] = '190.000.000';
        // Rp50-200 jt wajib PP
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), ['id_pp' => ''] + $isianPaket)->assertSessionHasErrors('id_pp');
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), $isianPaket)->assertRedirect();
        $this->assertSame(2, $paket->fresh()->Versi_pengadaan);
        $this->assertSame(Alur::P_REVIEW_PP, $paket->fresh()->Status_pengadaan);
        $this->assertSame('Pengadaan Langsung', $paket->fresh()->Metode_pengadaan);
        $this->kunjungiSemuaHalaman('review-pp');

        // PP meninjau: catatan, kembalikan (revisi), lalu setujui -> langsung ke tahap kontrak (tanpa PPK)
        $this->actingAs($pp)->get(route('pp.pengadaan.show', $paket->Id_pengadaan))->assertOk()->assertSee('Konfirmasi Review');
        $this->actingAs($pp)->post(route('pp.pengadaan.catatan', $paket->Id_pengadaan), ['catatan' => 'Spesifikasi sudah sesuai.'])->assertRedirect();
        $this->assertSame(Alur::P_REVIEW_PP, $paket->fresh()->Status_pengadaan);
        $this->actingAs($pp)->post(route('pp.pengadaan.catatan', $paket->Id_pengadaan), ['catatan' => 'Tambahkan brosur.', 'kembalikan' => '1'])->assertRedirect();
        $this->assertSame(Alur::P_REVISI, $paket->fresh()->Status_pengadaan);
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $paket->Id_pengadaan))->assertOk()->assertSee('Tambahkan brosur.');
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), $isianPaket)->assertRedirect();
        $this->actingAs($pp)->post(route('pp.pengadaan.konfirmasi', $paket->Id_pengadaan))->assertRedirect();
        $this->assertSame(Alur::P_KONTRAK, $paket->fresh()->Status_pengadaan);
        $this->kunjungiSemuaHalaman('kontrak');

        // 7. Kontrak/SPK + jadwal termin & pengingat (FR-19, FR-20)
        $this->actingAs($ppbj)->get(route('ppbj.kontrak.edit', $paket->Id_pengadaan))->assertOk();
        $this->actingAs($ppbj)->post(route('ppbj.kontrak.update', $paket->Id_pengadaan), [
            'dokumen_resmi' => $this->pdf('kontrak.pdf'), 'nomor_dokumen' => 'KTR/UJI/001', 'jenis_dokumen' => 'Surat Kontrak',
            'nilai' => '190.000.000', 'status' => 'Kontrak Terbit',
            'tanggal_terbit' => now()->toDateString(), 'tanggal_mulai' => now()->toDateString(),
            'target_pengiriman' => now()->addDays(2)->toDateString(), 'tanggal_pengingat' => now()->toDateString(),
            'jumlah_termin' => '2',
            'termin_1_nominal' => '100.000.000', 'termin_1_tanggal' => now()->addDays(10)->toDateString(),
            'termin_2_nominal' => '90.000.000', 'termin_2_tanggal' => now()->addDays(20)->toDateString(),
        ])->assertRedirect(route('ppbj.kontrak.show', $paket->Id_pengadaan));
        $paket->refresh();
        $this->assertSame(Alur::P_PENGIRIMAN, $paket->Status_pengadaan);
        $this->assertSame(2, $paket->terminPengadaan()->count());
        $this->kunjungiSemuaHalaman('pengiriman');

        // 8. Pengingat H-2 (FR-21): target pengiriman 2 hari lagi -> notifikasi Reminder ke PPBJ, PPK, Keuangan
        $this->assertGreaterThan(0, Pengingat::proses());
        $this->assertTrue(Notifikasi::where('Id_user', $this->akun('uji.keuangan@example.test')->Id_user)->where('Kategori', 'Reminder')->exists());
        $this->actingAs($ppk)->get(route('ppk.dashboard'))->assertOk()->assertSee('Pengingat Tenggat (H-2)');

        // 9. Penerimaan barang + foto + tanda tangan digital (FR-22..24)
        $perlengkapan = $this->akun('uji.perlengkapan@example.test');
        $this->actingAs($perlengkapan)->get(route('penerimaan.dokumentasi.show', $paket->Id_pengadaan))->assertOk()->assertSee('Tanda Tangan Digital');
        $this->actingAs($perlengkapan)->post(route('penerimaan.dokumentasi.store', $paket->Id_pengadaan), [
            'nama_penerima' => 'Petugas Gudang', 'unit_bagian' => 'Perlengkapan', 'tanggal_penerimaan' => now()->toDateString(),
            'catatan' => 'Lengkap', 'foto_barang' => [UploadedFile::fake()->image('foto1.jpg')],
            'dokumen_serah_terima' => $this->pdf('bast.pdf'), 'tanda_tangan' => $this->ttd(),
        ])->assertRedirect();
        $this->assertSame(Alur::P_DITERIMA, $paket->fresh()->Status_pengadaan);
        $this->assertNotNull($paket->penerimaan()->first()->Tanda_tangan);
        $this->kunjungiSemuaHalaman('diterima');

        // 10. Dua termin pembayaran: dokumen -> persetujuan paralel (FR-25) -> legal (FR-26) -> perintah (FR-27) -> Keuangan (FR-28/29)
        $wadir = $this->akun('uji.wadir2@example.test');
        $keuangan = $this->akun('uji.keuangan@example.test');

        foreach ([1, 2] as $termin) {
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.kirim', $paket->Id_pengadaan), [
                'aksi' => 'unggah', 'jenis_dokumen' => 'Invoice', 'dokumen_pembayaran' => $this->pdf("invoice-{$termin}.pdf"),
            ])->assertRedirect();
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.kirim', $paket->Id_pengadaan))->assertRedirect();
            $this->assertSame(Alur::P_PERSETUJUAN_BAYAR, $paket->fresh()->Status_pengadaan);
            $this->kunjungiSemuaHalaman('persetujuan-bayar-' . $termin);

            if ($termin === 1) {
                // Wadir 2 meminta revisi lebih dulu, PPBJ mengirim ulang
                $this->actingAs($wadir)->post(route('wadir2.pembayaran.keputusan', $paket->Id_pengadaan), [
                    'paket_id' => $paket->Id_pengadaan, 'keputusan' => 'revisi', 'alasan_persetujuan' => 'Invoice belum bermaterai.',
                ])->assertRedirect();
                $this->assertSame(Alur::P_DITERIMA, $paket->fresh()->Status_pengadaan);
                $this->actingAs($ppbj)->post(route('ppbj.pembayaran.kirim', $paket->Id_pengadaan))->assertRedirect();
            }

            // Persetujuan pembayaran = unggah memo (tanpa memo ditolak)
            $this->actingAs($wadir)->post(route('wadir2.pembayaran.keputusan', $paket->Id_pengadaan), ['paket_id' => $paket->Id_pengadaan, 'keputusan' => 'setuju'])
                ->assertSessionHasErrors('memo_persetujuan');
            $this->actingAs($wadir)->post(route('wadir2.pembayaran.keputusan', $paket->Id_pengadaan), ['paket_id' => $paket->Id_pengadaan, 'keputusan' => 'setuju', 'memo_persetujuan' => $this->pdf("Memo Bayar Wadir T{$termin}.pdf")]);
            $this->assertSame(Alur::P_PERSETUJUAN_BAYAR, $paket->fresh()->Status_pengadaan);
            $this->actingAs($ppk)->post(route('ppk.pembayaran.keputusan', $paket->Id_pengadaan), ['paket_id' => $paket->Id_pengadaan, 'keputusan' => 'setuju', 'memo_persetujuan' => $this->pdf("Memo Bayar PPK T{$termin}.pdf")]);
            $this->assertTrue(\App\Models\DokumenFile::where('Id_pengadaan', $paket->Id_pengadaan)->where('Kategori_dokumen', 'Memo Pembayaran PPK')->exists());
            $this->assertSame(Alur::P_SIAP_PERINTAH, $paket->fresh()->Status_pengadaan);
            $this->kunjungiSemuaHalaman('siap-perintah-' . $termin);

            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.terbitkan', $paket->Id_pengadaan))->assertSessionHasErrors('dokumen_legal');
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.legal', $paket->Id_pengadaan), ['dokumen_legal' => $this->pdf('npwp.pdf')])->assertRedirect();
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.terbitkan', $paket->Id_pengadaan))->assertRedirect();
            $this->assertSame(Alur::P_PEMBAYARAN, $paket->fresh()->Status_pengadaan);
            $this->kunjungiSemuaHalaman('pembayaran-' . $termin);

            $bayar = Pembayaran::where('Id_pengadaan', $paket->Id_pengadaan)->where('Termin_ke', $termin)->firstOrFail();
            $this->actingAs($keuangan)->get(route('keuangan.pembayaran.show', $bayar->Id_pembayaran))->assertOk();
            $this->actingAs($keuangan)->post(route('keuangan.pembayaran.realisasi', $bayar->Id_pembayaran), [
                'tanggal_pembayaran' => now()->toDateString(), 'jumlah_dibayar' => number_format((float) $bayar->Nominal_dibayar, 0, ',', '.'),
                'bukti_transfer' => $this->pdf('transfer.pdf'), 'pernyataan_dana' => '1',
            ])->assertRedirect();
            $this->assertSame('Lunas', $bayar->fresh()->Status_bayar);
        }

        $this->assertSame(Alur::P_SELESAI, $paket->fresh()->Status_pengadaan);
        $this->kunjungiSemuaHalaman('paket-selesai');
        // Alokasi kedua belum berpaket -> pengajuan belum selesai
        $this->assertSame(Alur::DIPROSES_PPBJ, $pengajuan->fresh()->Status_surat);

        // Paket kedua < Rp50 jt: routing Pengadaan Langsung, tanpa reviu PP/PPK
        $this->actingAs($ppbj)->post(route('ppbj.paket.store'), ['id_alokasi' => $alokasi[1]->Id_alokasi, 'jenis_pengadaan' => 'Barang', 'nominal' => '40.000.000'])->assertRedirect();
        $paket2 = Pengadaan::where('Id_alokasi', $alokasi[1]->Id_alokasi)->firstOrFail();
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket2->Id_pengadaan), [
            'aksi' => 'kirim', 'jenis_pengadaan' => 'Barang', 'vendor' => 'CV Kecil', 'id_ppk' => $ppk->Id_user, 'dokumen_resmi' => $this->pdf('spk.pdf'),
        ])->assertRedirect();
        $this->assertSame(Alur::P_KONTRAK, $paket2->fresh()->Status_pengadaan);

        // Tracking menampilkan 10 tahap; seluruh halaman tahap dapat dibuka
        $this->actingAs($ppk)->get(route('ppk.tracking.show', $pengajuan->Id_pengajuan))->assertOk()->assertSee('Alur Perjalanan Pengadaan');
        foreach (range(1, 5) as $nomor) {
            $this->actingAs($ppk)->get(route('ppk.tracking.tahap', [$pengajuan->Id_pengajuan, $nomor]))->assertOk();
        }
        $this->actingAs($this->akun('uji.userunit@example.test'))->get(route('unit.tracking.index', $pengajuan->Id_pengajuan))->assertOk();
        $this->actingAs($this->akun('uji.admin@example.test'))->get(route('admin.audit.index'))->assertOk()->assertSee('Realisasi Pembayaran');
    }

    public function test_revisi_permohonan_menaikkan_versi_dan_meminta_persetujuan_ulang(): void
    {
        $p = $this->ajukan('002/UJI/PBJ/2026');

        $this->actingAs($this->akun('uji.ppk@example.test'))
            ->post(route('ppk.permohonan.keputusan', $p->Id_pengajuan), ['permohonan_id' => $p->Id_pengajuan, 'keputusan' => 'revisi'])
            ->assertSessionHasErrors('alasan_persetujuan');

        $this->actingAs($this->akun('uji.ppk@example.test'))
            ->post(route('ppk.permohonan.keputusan', $p->Id_pengajuan), ['permohonan_id' => $p->Id_pengajuan, 'keputusan' => 'revisi', 'alasan_persetujuan' => 'Perbaiki RAB']);
        $this->assertSame(Alur::REVISI, $p->fresh()->Status_surat);

        $this->actingAs($this->akun('uji.userunit@example.test'))
            ->put(route('unit.permohonan.update', $p->Id_pengajuan), [
                'aksi' => 'kirim', 'nomor_surat' => $p->No_surat, 'judul_pengadaan' => 'Pengadaan Komputer Lab (revisi)',
                'asal_unit' => $p->Asal_surat, 'alasan_kebutuhan' => 'Revisi RAB', 'nilai_anggaran' => 'Rp 250.000.000',
            ])->assertRedirect();

        $p->refresh();
        $this->assertSame(Alur::MENUNGGU, $p->Status_surat);
        $this->assertSame(2, $p->Versi_pengajuan);
        $this->assertSame('250000000', $p->Nominal_pengadaan);
    }

    public function test_super_admin_dapat_membatalkan_pengadaan_dan_mengabari_pihak_terkait(): void
    {
        $p = $this->ajukan('003/UJI/PBJ/2026');
        $this->setujuiAwal($p);
        $admin = $this->akun('uji.admin@example.test');

        $this->actingAs($admin)->get(route('admin.dashboard.show', $p->Id_pengajuan))->assertOk()->assertSee('Batalkan Pengadaan');
        $this->actingAs($admin)->post(route('admin.pengajuan.batalkan', $p->Id_pengajuan), ['alasan' => 'Anggaran ditarik.'])->assertRedirect();

        $this->assertSame(Alur::DIBATALKAN, $p->fresh()->Status_surat);
        $this->assertTrue(Notifikasi::where('Id_user', $p->Id_user_pemohon)->where('Judul', 'Pengadaan Dibatalkan')->exists());
        $this->assertTrue(Notifikasi::where('Id_user', $this->akun('uji.ppbj@example.test')->Id_user)->where('Judul', 'Pengadaan Dibatalkan')->exists());
    }

    public function test_perencanaan_menolak_setuju_bila_split_belum_sama_dengan_nominal(): void
    {
        $p = $this->ajukan('004/UJI/PBJ/2026', '100.000.000');
        $this->setujuiAwal($p);

        $this->actingAs($this->akun('uji.perencanaan@example.test'))
            ->post(route('perencanaan.split-mak.store', $p->Id_pengajuan), ['nominal' => ['50.000.000'], 'mak_alokasi' => [Mak::value('Id_MAK')]])
            ->assertSessionHasErrors('nominal');

        $this->actingAs($this->akun('uji.perencanaan@example.test'))
            ->post(route('perencanaan.permohonan.keputusan', $p->Id_pengajuan), ['permohonan_id' => $p->Id_pengajuan, 'keputusan' => 'setuju'])
            ->assertSessionHasErrors('keputusan');
    }

    public function test_role_lain_tidak_dapat_mengakses_modul_yang_bukan_miliknya(): void
    {
        $this->actingAs($this->akun('uji.userunit@example.test'))->get(route('ppbj.dashboard'))->assertForbidden();
        $this->actingAs($this->akun('uji.keuangan@example.test'))->get(route('admin.pengguna.index'))->assertForbidden();
    }
}
