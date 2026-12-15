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

                'alasan_kebutuhan' => 'Peremajaan komputer laboratorium.',
                'nilai_anggaran' => $nominal,
                'dokumen_spesifikasi' => [$this->pdf('rab.pdf'), $this->pdf('spek teknis.pdf')],
            ])->assertRedirect();

        $p = PengajuanSurat::where('No_surat', $nomor)->firstOrFail();
        // Asal unit otomatis dari akun; satu isian Dokumen Spesifikasi berisi 2 file
        $this->assertSame($this->akun('uji.userunit@example.test')->unit?->Nama_unit ?? $this->akun('uji.userunit@example.test')->Asal_unit, $p->Asal_surat);
        $this->assertSame(2, $p->dokumen()->where('Kategori_dokumen', 'Spesifikasi')->count());

        return $p;
    }

    /** Kunjungi seluruh halaman GET untuk semua role dan pastikan tidak ada galat server (render view pada setiap keadaan). */
    private function kunjungiSemuaHalaman(string $tahap): void
    {
        $idPengajuan = PengajuanSurat::max('Id_pengajuan');
        $idPaket = Pengadaan::max('Id_pengadaan');
        $idBayar = Pembayaran::max('Id_pembayaran');

        $halaman = [
            'uji.userunit@example.test' => ['unit.dashboard', 'unit.permohonan.create', 'unit.notifikasi.index', 'unit.profil.show',
                ['unit.permohonan.show', $idPengajuan]],
            'uji.wadir2@example.test' => ['wadir2.dashboard', 'wadir2.mak.index', 'wadir2.pembayaran.index', 'wadir2.notifikasi.index', 'wadir2.profil.show',
                ['wadir2.permohonan.show', $idPengajuan], ['wadir2.mak.show', $idPengajuan], ['wadir2.pembayaran.show', $idPaket]],
            'uji.ppk2@example.test' => ['ppk.dashboard', 'ppk.mak.index', 'ppk.pengadaan.index', 'ppk.pembayaran.index', 'ppk.tracking.index', 'ppk.notifikasi.index', 'ppk.profil.show',
                ['ppk.permohonan.show', $idPengajuan], ['ppk.mak.show', $idPengajuan], ['ppk.pengadaan.show', $idPaket], ['ppk.pembayaran.show', $idPaket], ['ppk.tracking.show', $idPengajuan]],
            'uji.perencanaan@example.test' => ['perencanaan.dashboard', 'perencanaan.notifikasi.index', 'perencanaan.profil.show',
                ['perencanaan.permohonan.show', $idPengajuan], ['perencanaan.split-mak.show', $idPengajuan]],
            'uji.ppbj@example.test' => ['ppbj.dashboard', 'ppbj.pengadaan.index', 'ppbj.kontrak.index', 'ppbj.pembayaran.index', 'ppbj.notifikasi.index', 'ppbj.profil.show',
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
                ->post(route($prefix . '.permohonan.keputusan', $p->Id_pengajuan), ['permohonan_id' => $p->Id_pengajuan, 'keputusan' => 'setuju', 'alasan_persetujuan' => 'Dokumen lengkap dan sesuai.'])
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
            ->post(route('wadir2.permohonan.keputusan', $pengajuan->Id_pengajuan), ['permohonan_id' => $pengajuan->Id_pengajuan, 'keputusan' => 'setuju', 'alasan_persetujuan' => 'Dokumen lengkap dan sesuai.']);
        $this->assertSame(Alur::MENUNGGU, $pengajuan->fresh()->Status_surat);
        $this->actingAs($this->akun('uji.ppk@example.test'))
            ->post(route('ppk.permohonan.keputusan', $pengajuan->Id_pengajuan), ['permohonan_id' => $pengajuan->Id_pengajuan, 'keputusan' => 'setuju', 'alasan_persetujuan' => 'Dokumen lengkap dan sesuai.']);
        $this->assertSame(Alur::DISETUJUI_AWAL, $pengajuan->fresh()->Status_surat);
        $this->kunjungiSemuaHalaman('disetujui-awal');

        // 3. Perencanaan memilih 2 MAK (tanpa nominal), lalu menetapkan
        $perencanaan = $this->akun('uji.perencanaan@example.test');
        [$mak1, $mak2] = Mak::orderBy('Id_MAK')->take(2)->pluck('Id_MAK')->all();
        $this->actingAs($perencanaan)->get(route('perencanaan.split-mak.show', $pengajuan->Id_pengajuan))->assertOk()->assertDontSee('Jumlah Nominal');
        $this->actingAs($perencanaan)->post(route('perencanaan.split-mak.store', $pengajuan->Id_pengajuan), ['mak_alokasi' => [$mak1, $mak1]])
            ->assertSessionHasErrors('mak_alokasi.0');
        $this->actingAs($perencanaan)->post(route('perencanaan.split-mak.store', $pengajuan->Id_pengajuan), ['mak_alokasi' => [$mak1, $mak2]])->assertRedirect();
        $this->assertNull($pengajuan->alokasiMak()->first()->Nominal_alokasi);
        $this->actingAs($perencanaan)->post(route('perencanaan.permohonan.keputusan', $pengajuan->Id_pengajuan), [
            'permohonan_id' => $pengajuan->Id_pengajuan,
        ])->assertRedirect();
        $this->assertSame(Alur::MENUNGGU_MEMO, $pengajuan->fresh()->Status_surat);
        $this->kunjungiSemuaHalaman('menunggu-memo');

        // 4. Memo Wadir 2 & PPK (boleh lebih dari satu berkas) -> otomatis diteruskan ke PPBJ (FR-15)
        foreach (['wadir2' => 'uji.wadir2@example.test', 'ppk' => 'uji.ppk@example.test'] as $prefix => $email) {
            $this->actingAs($this->akun($email))->get(route($prefix . '.mak.show', $pengajuan->Id_pengajuan))->assertOk()->assertSee('Terbitkan Memo')->assertSee('Nilai Anggaran Permohonan');
            $this->actingAs($this->akun($email))->post(route($prefix . '.mak.memo', $pengajuan->Id_pengajuan), [
                'memo_persetujuan' => [$this->pdf('memo.pdf'), $this->pdf('lampiran memo.pdf')],
            ])->assertRedirect();
        }
        $this->assertSame(Alur::DIPROSES_PPBJ, $pengajuan->fresh()->Status_surat);

        // 5. PPBJ (menu Pengadaan) membagi anggaran permohonan Rp300 jt ke paket per MAK (FR-16)
        $ppbj = $this->akun('uji.ppbj@example.test');
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.index'))->assertOk()->assertSee($pengajuan->No_surat)->assertSee('Penentuan Paket Pengadaan');
        $alokasi = $pengajuan->alokasiMak()->orderBy('Urutan_alokasi')->get();
        $this->actingAs($ppbj)->post(route('ppbj.paket.store'), [
            'id_alokasi' => $alokasi[0]->Id_alokasi, 'jenis_pengadaan' => 'Barang', 'nominal' => '240.000.000',
        ])->assertRedirect();
        $paket = Pengadaan::where('Id_alokasi', $alokasi[0]->Id_alokasi)->firstOrFail();
        $this->assertSame(Alur::P_DRAFT, $paket->Status_pengadaan);
        // Ringkasan alokasi memakai nilai permohonan (input User): sisa Rp60 jt untuk MAK kedua
        $this->actingAs($ppbj)->get(route('ppbj.paket.split', $alokasi[1]->Id_alokasi))->assertOk()->assertSee('Rp 300.000.000')->assertSee('Rp 60.000.000');
        $this->actingAs($ppbj)->post(route('ppbj.paket.split.simpan', $alokasi[1]->Id_alokasi), ['paket' => [
            ['jenis' => 'Barang', 'nominal' => '50.000.000'], ['jenis' => 'Jasa', 'nominal' => '20.000.000'],
        ]])->assertSessionHasErrors('paket');
        $this->actingAs($ppbj)->post(route('ppbj.paket.split.simpan', $alokasi[1]->Id_alokasi), ['paket' => [
            ['jenis' => 'Barang', 'nominal' => '50.000.000'], ['jenis' => 'Jasa', 'nominal' => '10.000.000'],
        ]])->assertRedirect(route('ppbj.paket.split', $alokasi[1]->Id_alokasi));
        [$paketPp, $paketLangsung] = Pengadaan::where('Id_alokasi', $alokasi[1]->Id_alokasi)->orderBy('Id_pengadaan')->get()->all();
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.index', ['status' => 'sudah']))->assertOk()->assertSee('BERPAKET');
        $this->kunjungiSemuaHalaman('paket-draf');

        $pp = $this->akun('uji.pp@example.test');
        $ppk = $this->akun('uji.ppk2@example.test');
        // Paket A Rp240 jt (> Rp200 jt) -> Direviu PPK. Tidak ada isian anggaran akhir; dokumen boleh lebih dari satu
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $paket->Id_pengadaan))->assertOk()->assertDontSee('Anggaran Akhir');
        $isianPaket = [
            'aksi' => 'kirim', 'metode_pengadaan' => 'Tender', 'vendor' => 'PT Uji Sejahtera', 'id_ppk' => $ppk->Id_user,
            'dokumen_resmi' => [$this->pdf('dokumen-resmi.pdf'), $this->pdf('HPS.pdf')],
        ];
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), ['metode_pengadaan' => ''] + $isianPaket)->assertSessionHasErrors('metode_pengadaan');
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), $isianPaket)->assertRedirect(route('ppbj.dashboard'));
        $this->assertSame(Alur::P_REVIEW_PPK, $paket->fresh()->Status_pengadaan);
        $this->assertSame(2, \App\Models\DokumenFile::where('Id_pengadaan', $paket->Id_pengadaan)->where('Kategori_dokumen', 'Dokumen Resmi')->count());
        $this->assertSame('dokumen-resmi.pdf', basename(\App\Models\DokumenFile::where('Id_pengadaan', $paket->Id_pengadaan)->orderBy('Id_dokumen')->value('File_path')));
        $this->assertSame('Langsung', \App\Support\MetodePengadaan::routing(49_999_999));
        $this->assertSame('PP', \App\Support\MetodePengadaan::routing(50_000_000));
        $this->assertSame('PP', \App\Support\MetodePengadaan::routing(200_000_000));
        $this->assertSame('PPK', \App\Support\MetodePengadaan::routing(200_000_001));
        $this->kunjungiSemuaHalaman('review-ppk');

        // 6. PPK (hanya yang ditugaskan) mengembalikan -> PPBJ kirim ulang -> PPK menyetujui
        $this->actingAs($this->akun('uji.ppk@example.test'))->get(route('ppk.pengadaan.show', $paket->Id_pengadaan))->assertNotFound();
        $this->actingAs($ppk)->post(route('ppk.pengadaan.kembalikan', $paket->Id_pengadaan), ['catatan_perbaikan' => 'Lengkapi garansi.'])->assertRedirect();
        $this->assertSame(Alur::P_REVISI, $paket->fresh()->Status_pengadaan);
        $this->kunjungiSemuaHalaman('revisi-paket');
        $this->actingAs($ppbj)->get(route('ppbj.pengadaan.show', $paket->Id_pengadaan))->assertOk()->assertSee('Lengkapi garansi.')->assertSee('paket wajib direviu PPK');
        unset($isianPaket['dokumen_resmi']);
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paket->Id_pengadaan), $isianPaket)->assertRedirect();
        $this->assertSame(2, $paket->fresh()->Versi_pengadaan);
        $this->actingAs($ppk)->post(route('ppk.pengadaan.konfirmasi', $paket->Id_pengadaan))->assertRedirect();
        $this->assertSame(Alur::P_KONTRAK, $paket->fresh()->Status_pengadaan);

        // Paket B Rp50 jt -> Direviu PP (PP ditunjuk otomatis) lalu PPK: catatan, kembalikan, setujui PP, PPK kembalikan/konfirmasi -> kontrak
        $isianPp = ['aksi' => 'kirim', 'metode_pengadaan' => 'Pengadaan Langsung', 'vendor' => 'CV Mitra', 'id_ppk' => $ppk->Id_user, 'dokumen_resmi' => [$this->pdf('spk-b.pdf')]];
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paketPp->Id_pengadaan), $isianPp)->assertRedirect();
        $this->assertSame(Alur::P_REVIEW_PP, $paketPp->fresh()->Status_pengadaan);
        $this->assertSame($pp->Id_user, $paketPp->fresh()->penugasanPP?->Id_user_pp);
        $this->actingAs($ppbj)->get(route('ppbj.dashboard'))->assertOk()->assertSee('Review di PP');
        $this->kunjungiSemuaHalaman('review-pp');
        $this->actingAs($pp)->get(route('pp.pengadaan.show', $paketPp->Id_pengadaan))->assertOk()->assertSee('Konfirmasi Review');
        $this->actingAs($pp)->post(route('pp.pengadaan.catatan', $paketPp->Id_pengadaan), ['catatan' => 'Spesifikasi sudah sesuai.'])->assertRedirect();
        $this->actingAs($pp)->post(route('pp.pengadaan.catatan', $paketPp->Id_pengadaan), ['catatan' => 'Tambahkan brosur.', 'kembalikan' => '1'])->assertRedirect();
        $this->assertSame(Alur::P_REVISI, $paketPp->fresh()->Status_pengadaan);
        unset($isianPp['dokumen_resmi']);
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paketPp->Id_pengadaan), $isianPp)->assertRedirect();
        $this->actingAs($pp)->post(route('pp.pengadaan.konfirmasi', $paketPp->Id_pengadaan))->assertRedirect();
        // Setelah PP, paket wajib dikonfirmasi PPK; PPK dapat mengembalikan ke PPBJ
        $this->assertSame(Alur::P_REVIEW_PPK, $paketPp->fresh()->Status_pengadaan);
        $this->assertSame($ppk->Id_user, $paketPp->fresh()->penugasanPPK?->Id_user_ppk);
        $this->actingAs($ppk)->get(route('ppk.pengadaan.show', $paketPp->Id_pengadaan))->assertOk()->assertSee('Konfirmasi Review')->assertSee('Kembalikan Untuk Perbaikan');
        $this->actingAs($ppk)->post(route('ppk.pengadaan.kembalikan', $paketPp->Id_pengadaan), ['catatan_perbaikan' => 'Lengkapi HPS.'])->assertRedirect();
        $this->assertSame(Alur::P_REVISI, $paketPp->fresh()->Status_pengadaan);
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paketPp->Id_pengadaan), $isianPp)->assertRedirect();
        $this->assertSame(Alur::P_REVIEW_PP, $paketPp->fresh()->Status_pengadaan);
        // Selama masih di PP, PPK belum bisa konfirmasi (tombol disembunyikan, permintaan ditolak dengan pesan jelas)
        $this->actingAs($ppk)->get(route('ppk.pengadaan.show', $paketPp->Id_pengadaan))->assertOk()->assertDontSee('data-buka-modal="modal-konfirmasi-review"', false);
        $this->actingAs($ppk)->post(route('ppk.pengadaan.konfirmasi', $paketPp->Id_pengadaan))->assertSessionHasErrors('catatan_perbaikan');
        $this->actingAs($pp)->post(route('pp.pengadaan.konfirmasi', $paketPp->Id_pengadaan))->assertRedirect();
        $this->actingAs($ppk)->post(route('ppk.pengadaan.konfirmasi', $paketPp->Id_pengadaan))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(Alur::P_KONTRAK, $paketPp->fresh()->Status_pengadaan);

        // Paket C Rp10 jt (< Rp50 jt) -> Pengadaan Langsung tanpa reviu
        $this->actingAs($ppbj)->post(route('ppbj.pengadaan.update', $paketLangsung->Id_pengadaan), [
            'aksi' => 'kirim', 'metode_pengadaan' => 'Pengadaan Langsung', 'vendor' => 'CV Kecil', 'id_ppk' => $ppk->Id_user, 'dokumen_resmi' => [$this->pdf('spk.pdf')],
        ])->assertRedirect();
        $this->assertSame(Alur::P_KONTRAK, $paketLangsung->fresh()->Status_pengadaan);
        $paket2 = $paketLangsung;
        $this->kunjungiSemuaHalaman('kontrak');

        // 7. Kontrak/SPK: tanpa isian nilai & status (otomatis), jenis Kwitansi, termin bebas (FR-19, FR-20)
        $this->actingAs($ppbj)->get(route('ppbj.kontrak.edit', $paket->Id_pengadaan))->assertOk()->assertSee('Kwitansi')->assertDontSee('name="nilai"', false);
        $this->actingAs($ppbj)->post(route('ppbj.kontrak.update', $paket->Id_pengadaan), [
            'dokumen_resmi' => [$this->pdf('kontrak.pdf')], 'nomor_dokumen' => 'KTR/UJI/001', 'jenis_dokumen' => 'Kwitansi',
            'tanggal_terbit' => now()->toDateString(),
            'target_pengiriman' => now()->addDays(2)->toDateString(), 'tanggal_pengingat' => now()->toDateString(),
            'termin' => [
                ['nominal' => '140.000.000', 'tanggal' => now()->addDays(10)->toDateString()],
                ['nominal' => '100.000.000', 'tanggal' => now()->addDays(20)->toDateString()],
            ],
        ])->assertRedirect(route('ppbj.kontrak.show', $paket->Id_pengadaan));
        $this->assertSame('Kontrak Terbit', $paket->fresh()->Status_kontrak);
        $paket->refresh();
        $this->assertSame(Alur::P_PENGIRIMAN, $paket->Status_pengadaan);
        $this->assertSame(2, $paket->terminPengadaan()->count());
        // Nomor pengadaan berurut otomatis (angka)
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $paket->Nomor_pengadaan);
        $this->kunjungiSemuaHalaman('pengiriman');

        // 8. Pengingat H-2 (FR-21): target pengiriman 2 hari lagi -> notifikasi Reminder ke PPBJ, PPK, Keuangan
        $this->assertGreaterThan(0, Pengingat::proses());
        $this->assertTrue(Notifikasi::where('Id_user', $this->akun('uji.keuangan@example.test')->Id_user)->where('Kategori', 'Reminder')->exists());
        $this->actingAs($ppk)->get(route('ppk.dashboard'))->assertOk()->assertSee('Pengingat Tenggat (H-2)');

        // 9. Penerimaan barang + foto + tanda tangan digital (FR-22..24)
        $perlengkapan = $this->akun('uji.perlengkapan@example.test');
        $this->actingAs($perlengkapan)->get(route('penerimaan.dokumentasi.show', $paket->Id_pengadaan))->assertOk()->assertSee('Dokumen Pendukung')->assertDontSee('Tanda Tangan Digital');
        $this->actingAs($perlengkapan)->post(route('penerimaan.dokumentasi.store', $paket->Id_pengadaan), [
            'nama_penerima' => 'Petugas Gudang', 'tanggal_penerimaan' => now()->toDateString(),
            'catatan' => 'Lengkap', 'foto_barang' => [UploadedFile::fake()->image('foto1.jpg')],
            'dokumen_pendukung' => [$this->pdf('bast.pdf'), $this->pdf('sertifikat uji.pdf')],
        ])->assertRedirect();
        $this->assertSame(Alur::P_DITERIMA, $paket->fresh()->Status_pengadaan);
        $this->assertSame(2, $paket->dokumen()->where('Kategori_dokumen', 'Dokumen Pendukung')->count());
        $this->kunjungiSemuaHalaman('diterima');

        // 10. Dua termin pembayaran: dokumen -> persetujuan paralel (FR-25) -> legal (FR-26) -> perintah (FR-27) -> Keuangan (FR-28/29)
        $wadir = $this->akun('uji.wadir2@example.test');
        $keuangan = $this->akun('uji.keuangan@example.test');

        foreach ([1, 2] as $termin) {
            // Tanpa berkas -> ditolak; dokumen ikut terkirim bersama tombol Kirim (tanpa tombol simpan terpisah)
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.kirim', $paket->Id_pengadaan))->assertSessionHasErrors('dokumen_pembayaran');
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.kirim', $paket->Id_pengadaan), [
                'dokumen_pembayaran' => [$this->pdf("invoice-{$termin}.pdf"), $this->pdf("kuitansi-{$termin}.pdf")],
            ])->assertRedirect();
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
            $this->actingAs($wadir)->post(route('wadir2.pembayaran.keputusan', $paket->Id_pengadaan), ['paket_id' => $paket->Id_pengadaan, 'keputusan' => 'setuju', 'alasan_persetujuan' => 'Dokumen lengkap, silakan terbitkan perintah bayar.', 'memo_persetujuan' => [$this->pdf("Memo Bayar Wadir T{$termin}.pdf")]]);
            $this->assertSame(Alur::P_PERSETUJUAN_BAYAR, $paket->fresh()->Status_pengadaan);
            $this->actingAs($ppk)->post(route('ppk.pembayaran.keputusan', $paket->Id_pengadaan), ['paket_id' => $paket->Id_pengadaan, 'keputusan' => 'setuju', 'alasan_persetujuan' => 'Disetujui PPK.', 'memo_persetujuan' => [$this->pdf("Memo Bayar PPK T{$termin}.pdf")]]);
            $this->assertTrue(\App\Models\DokumenFile::where('Id_pengadaan', $paket->Id_pengadaan)->where('Kategori_dokumen', 'Memo Pembayaran PPK')->exists());
            // Pesan Wadir 2 & PPK tampil di halaman PPBJ
            $this->actingAs($ppbj)->get(route('ppbj.pembayaran.show', $paket->Id_pengadaan))->assertOk()->assertSee('Disetujui PPK.');
            $this->assertSame(Alur::P_SIAP_PERINTAH, $paket->fresh()->Status_pengadaan);
            $this->kunjungiSemuaHalaman('siap-perintah-' . $termin);

            $this->actingAs($ppbj)->get(route('ppbj.pembayaran.show', $paket->Id_pengadaan))->assertOk()->assertDontSee('Dokumen Legal Vendor');
            $this->actingAs($ppbj)->post(route('ppbj.pembayaran.terbitkan', $paket->Id_pengadaan))->assertRedirect();
            $this->assertSame(Alur::P_PEMBAYARAN, $paket->fresh()->Status_pengadaan);
            $this->kunjungiSemuaHalaman('pembayaran-' . $termin);

            $bayar = Pembayaran::where('Id_pengadaan', $paket->Id_pengadaan)->where('Termin_ke', $termin)->firstOrFail();
            $this->actingAs($keuangan)->get(route('keuangan.pembayaran.show', $bayar->Id_pembayaran))->assertOk();
            $this->actingAs($keuangan)->post(route('keuangan.pembayaran.realisasi', $bayar->Id_pembayaran), [
                'tanggal_pembayaran' => now()->toDateString(), 'jumlah_dibayar' => number_format((float) $bayar->Nominal_dibayar, 0, ',', '.'),
                'nilai_bruto' => number_format((float) $bayar->Nominal_dibayar, 0, ',', '.'),
                'nilai_netto' => number_format((float) $bayar->Nominal_dibayar * 0.9, 0, ',', '.'),
                'bukti_transfer' => [$this->pdf('transfer.pdf'), $this->pdf('rekening koran.pdf')], 'pernyataan_dana' => '1',
            ])->assertRedirect();
            $this->assertSame((int) $bayar->Nominal_dibayar, (int) $bayar->fresh()->Bruto);
            $this->actingAs($keuangan)->get(route('keuangan.pembayaran.show', $bayar->Id_pembayaran))->assertOk()->assertSee('Nilai Netto');
            $this->assertSame('Lunas', $bayar->fresh()->Status_bayar);
        }

        $this->assertSame(Alur::P_SELESAI, $paket->fresh()->Status_pengadaan);
        $this->kunjungiSemuaHalaman('paket-selesai');
        // Paket lain belum selesai -> pengajuan belum selesai
        $this->assertSame(Alur::DIPROSES_PPBJ, $pengajuan->fresh()->Status_surat);


        // Tracking per paket: User memilih permohonan -> MAK -> paket; PPK juga bisa melacak per paket
        $this->actingAs($this->akun('uji.userunit@example.test'))
            ->get(route('unit.permohonan.show', ['id' => $pengajuan->Id_pengajuan, 'mak' => $alokasi[1]->Id_alokasi, 'paket' => $paket2->Id_pengadaan, 'lacak' => 1]))
            ->assertOk()->assertSee('Lacak per Paket Pengadaan')->assertSee($paket2->kode())->assertSee('Kontrak/SPK di PPBJ');
        $this->actingAs($ppk)->get(route('ppk.tracking.show', ['id' => $pengajuan->Id_pengajuan, 'paket' => $paket2->Id_pengadaan]))
            ->assertOk()->assertSee($paket2->kode());
        $this->actingAs($ppk)->get(route('ppk.tracking.tahap', ['id' => $pengajuan->Id_pengajuan, 'nomor' => 6, 'paket' => $paket2->Id_pengadaan]))->assertOk();

        // Kartu ringkasan & filter status setiap role
        $this->periksaKartuDanStatus();

        // Tracking menampilkan 10 tahap; seluruh halaman tahap dapat dibuka
        $this->actingAs($ppk)->get(route('ppk.tracking.show', $pengajuan->Id_pengajuan))->assertOk()->assertSee('Alur Perjalanan Pengadaan');
        foreach (range(1, 5) as $nomor) {
            $this->actingAs($ppk)->get(route('ppk.tracking.tahap', [$pengajuan->Id_pengajuan, $nomor]))->assertOk();
        }
        $this->actingAs($this->akun('uji.userunit@example.test'))->get(route('unit.permohonan.show', $pengajuan->Id_pengajuan))->assertOk()->assertSee('Alur');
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
                'alasan_kebutuhan' => 'Revisi RAB', 'nilai_anggaran' => 'Rp 250.000.000',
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

    public function test_perencanaan_tidak_bisa_menetapkan_tanpa_mak(): void
    {
        $p = $this->ajukan('004/UJI/PBJ/2026', '100.000.000');
        $this->setujuiAwal($p);

        $this->actingAs($this->akun('uji.perencanaan@example.test'))
            ->post(route('perencanaan.split-mak.store', $p->Id_pengajuan), ['mak_alokasi' => []])
            ->assertSessionHasErrors('mak_alokasi');

        $this->actingAs($this->akun('uji.perencanaan@example.test'))
            ->post(route('perencanaan.permohonan.keputusan', $p->Id_pengajuan), ['permohonan_id' => $p->Id_pengajuan, 'keputusan' => 'setuju', 'alasan_persetujuan' => 'Dokumen lengkap dan sesuai.'])
            ->assertSessionHasErrors('keputusan');
    }

    public function test_role_lain_tidak_dapat_mengakses_modul_yang_bukan_miliknya(): void
    {
        $this->actingAs($this->akun('uji.userunit@example.test'))->get(route('ppbj.dashboard'))->assertForbidden();
        $this->actingAs($this->akun('uji.keuangan@example.test'))->get(route('admin.pengguna.index'))->assertForbidden();
    }

    /**
     * Setiap kartu ringkasan yang dapat diklik harus menyaring tabel dengan jumlah baris sama dengan angka kartu,
     * dan setiap filter status menghasilkan halaman yang valid (FR-30, status di setiap role).
     */
    private function periksaKartuDanStatus(): void
    {
        $halaman = [
            'uji.userunit@example.test' => ['unit.dashboard'],
            'uji.wadir2@example.test' => ['wadir2.dashboard', 'wadir2.mak.index', 'wadir2.pembayaran.index'],
            'uji.ppk2@example.test' => ['ppk.dashboard', 'ppk.mak.index', 'ppk.pembayaran.index', 'ppk.pengadaan.index', 'ppk.tracking.index'],
            'uji.perencanaan@example.test' => ['perencanaan.dashboard'],
            'uji.pp@example.test' => ['pp.dashboard'],
            'uji.ppbj@example.test' => ['ppbj.dashboard', 'ppbj.pengadaan.index', 'ppbj.kontrak.index', 'ppbj.pembayaran.index'],
            'uji.perlengkapan@example.test' => ['penerimaan.dashboard'],
            'uji.keuangan@example.test' => ['keuangan.dashboard'],
            'uji.admin@example.test' => ['admin.dashboard', 'admin.pengajuan.index', 'admin.pengadaan.index', 'admin.pembayaran.index', 'admin.penerimaan.index', 'admin.reminder.index', 'admin.pengguna.index', 'admin.dokumen.index', 'admin.alokasi.index', 'admin.termin.index', 'admin.approval.index', 'admin.mak.index', 'admin.unit.index', 'admin.role.index', 'admin.referensi.index', 'admin.notifikasi.index', 'admin.audit.index'],
        ];

        foreach ($halaman as $email => $rute) {
            $akun = $this->akun($email);
            foreach ($rute as $nama) {
                $awal = $this->actingAs($akun)->get(route($nama))->assertOk();
                $data = $awal->original->getData();
                $kartu = $data['ringkasan'] ?? $data['summaryCards'] ?? $data['kartu'] ?? [];
                $diklik = 0;

                $this->assertGreaterThanOrEqual(2, count($kartu), "[{$nama}] minimal 2 kartu");
                $this->assertLessThanOrEqual(5, count($kartu), "[{$nama}] maksimal 5 kartu");
                $kunci = collect($kartu)->map(fn ($k) => $k['url'] ?? ($k['status'] ?? null))->filter(fn ($v) => $v !== null && $v !== '');
                $this->assertSame($kunci->count(), $kunci->unique()->count(), "[{$nama}] ada dua kartu dengan filter yang sama");

                foreach ($kartu as $k) {
                    $status = $k['status'] ?? null;
                    $this->assertTrue(isset($k['url']) || $status !== null || str_starts_with((string) $k['label'], 'Total'), "[{$nama}] kartu \"{$k['label']}\" tidak punya filter");
                    if ($status === null || $status === '') {
                        continue;
                    }
                    $diklik++;
                    $res = $this->actingAs($akun)->get(route($nama, ['status' => $status]))->assertOk();
                    $total = $res->original->getData()['paginasi']['total'] ?? null;
                    if ($total !== null) {
                        $this->assertSame((int) $k['jumlah'], (int) $total, "[{$nama}] kartu \"" . str_replace("\n", ' ', $k['label']) . "\" ({$status}) tidak sama dengan isi tabel");
                    }
                }

                if ($nama !== 'admin.pengguna.index' && count($kartu) > 0) {
                    $this->assertGreaterThan(0, $diklik, "[{$nama}] tidak ada kartu yang dapat diklik");
                }
            }
        }
    }
}
