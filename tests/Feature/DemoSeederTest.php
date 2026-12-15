<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\User;
use App\Support\Alur;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Data demo mencakup setiap tahap dan seluruh halaman semua role tampil tanpa galat untuk setiap data demo. */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_demo_lengkap_dan_semua_halaman_tampil(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class); // aman dijalankan ulang

        $demo = PengajuanSurat::where('No_surat', 'like', '%/DEMO/2026')->get();
        $this->assertCount(10, $demo);
        foreach ([Alur::DRAFT, Alur::MENUNGGU, Alur::REVISI, Alur::DITOLAK, Alur::DISETUJUI_AWAL, Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ, Alur::SELESAI, Alur::DIBATALKAN] as $s) {
            $this->assertTrue($demo->contains('Status_surat', $s), "Tidak ada permohonan demo berstatus {$s}");
        }
        $paket = Pengadaan::whereIn('Id_pengajuan', $demo->pluck('Id_pengajuan'))->get();
        foreach ([Alur::P_DRAFT, Alur::P_REVIEW_PP, Alur::P_REVIEW_PPK, Alur::P_REVISI, Alur::P_KONTRAK, Alur::P_PENGIRIMAN, Alur::P_DITERIMA,
            Alur::P_PERSETUJUAN_BAYAR, Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN, Alur::P_SELESAI, Alur::P_DIBATALKAN] as $s) {
            $this->assertTrue($paket->contains('Status_pengadaan', $s), "Tidak ada paket demo berstatus {$s}");
        }

        $akun = fn (string $email) => User::where('Email_user', $email)->firstOrFail();
        $halamanTetap = [
            'uji.userunit@example.test' => ['unit.dashboard', 'unit.notifikasi.index'],
            'uji.wadir2@example.test' => ['wadir2.dashboard', 'wadir2.mak.index', 'wadir2.pembayaran.index'],
            'uji.ppk@example.test' => ['ppk.dashboard', 'ppk.mak.index', 'ppk.pengadaan.index', 'ppk.pembayaran.index', 'ppk.tracking.index'],
            'uji.perencanaan@example.test' => ['perencanaan.dashboard'],
            'uji.ppbj@example.test' => ['ppbj.dashboard', 'ppbj.pengadaan.index', 'ppbj.kontrak.index', 'ppbj.pembayaran.index'],
            'uji.pp@example.test' => ['pp.dashboard'],
            'uji.perlengkapan@example.test' => ['penerimaan.dashboard'],
            'uji.keuangan@example.test' => ['keuangan.dashboard'],
            'uji.admin@example.test' => array_merge(['admin.dashboard'], array_map(fn ($b) => "admin.{$b}.index", \App\Support\Admin\DataAdmin::BAGIAN)),
        ];
        foreach ($halamanTetap as $email => $daftar) {
            foreach ($daftar as $rute) {
                $this->cek($akun($email), $rute, []);
            }
        }

        // Halaman detail untuk setiap permohonan & paket demo (404/403 boleh bila memang bukan wewenang/tahapnya, 500 tidak)
        foreach ($demo as $p) {
            $this->cek($akun('uji.userunit@example.test'), 'unit.permohonan.show', $p->Id_pengajuan);
            $this->cek($akun('uji.ppk@example.test'), 'ppk.tracking.show', $p->Id_pengajuan);
            $this->cek($akun('uji.admin@example.test'), 'admin.dashboard.show', $p->Id_pengajuan);
            foreach (['wadir2.permohonan.show', 'wadir2.mak.show'] as $r) {
                $this->cek($akun('uji.wadir2@example.test'), $r, $p->Id_pengajuan);
            }
            $this->cek($akun('uji.perencanaan@example.test'), 'perencanaan.permohonan.show', $p->Id_pengajuan);
            foreach (range(1, 10) as $n) {
                $this->cek($akun('uji.ppk@example.test'), 'ppk.tracking.tahap', [$p->Id_pengajuan, $n]);
            }
        }
        foreach ($paket as $k) {
            foreach (['ppbj.pengadaan.show', 'ppbj.kontrak.show', 'ppbj.kontrak.edit', 'ppbj.pembayaran.show'] as $r) {
                $this->cek($akun('uji.ppbj@example.test'), $r, $k->Id_pengadaan);
            }
            $this->cek($akun('uji.ppk@example.test'), 'ppk.pengadaan.show', $k->Id_pengadaan);
            $this->cek($akun('uji.pp@example.test'), 'pp.pengadaan.show', $k->Id_pengadaan);
            $this->cek($akun('uji.wadir2@example.test'), 'wadir2.pembayaran.show', $k->Id_pengadaan);
            $this->cek($akun('uji.perlengkapan@example.test'), 'penerimaan.dokumentasi.show', $k->Id_pengadaan);
        }
        foreach (Pembayaran::pluck('Id_pembayaran') as $id) {
            $this->cek($akun('uji.keuangan@example.test'), 'keuangan.pembayaran.show', $id);
        }

        // Tracking memakai waktu nyata dari riwayat (bukan hanya tanggal surat)
        $besar = $demo->firstWhere('Judul_surat', 'Pengadaan Laboratorium Komputer Terpadu');
        $this->actingAs($akun('uji.ppk@example.test'))->get(route('ppk.tracking.show', $besar->Id_pengajuan))->assertOk()->assertSee('WIB');
    }

    private function cek(User $user, string $rute, mixed $param): void
    {
        $res = $this->actingAs($user)->get(route($rute, $param));
        $this->assertLessThan(500, $res->getStatusCode(), "{$rute}(" . json_encode($param) . ') sebagai ' . $user->Email_user . ': ' . substr((string) ($res->exception?->getMessage() ?? ''), 0, 300));
        if ($res->getStatusCode() === 200) {
            $this->assertStringContainsString('</html>', (string) $res->getContent(), "{$rute} terpotong");
        }
    }
}
