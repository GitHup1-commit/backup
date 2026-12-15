<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Alur;
use App\Support\Keuangan\DataPenerimaan;
use App\Support\Ppk\DataTahap;
use App\Support\Ppk\DataTracking;
use App\Support\Wadir2\DataPembayaran;

/**
 * Menampilkan detail satu tahap pada "Alur Perjalanan Pengadaan" (dibuka dengan mengklik tahap di Detail Tracking).
 * Dipakai bersama oleh PPK (Ppk\TrackingController) dan Super Admin (Admin\DashboardController).
 * Hanya tahap yang sudah selesai atau sedang berjalan yang dapat dibuka; tahap "Yang akan datang" mengembalikan 404.
 * Tahap 5-10 memakai paket yang dipilih di Detail Tracking (?paket=), bila tidak ada paket yang mewakili pengajuan (paket paling lambat).
 * Setiap tahap membuka halaman yang isinya sesuai judul tahap:
 *   1 Permohonan Diajukan      -> data permohonan + kartu Unit Pengusul
 *   2 Persetujuan Wadir 2/PPK  -> data permohonan + kartu Wadir 2 & PPK
 *   3 Perencanaan/MAK          -> data permohonan + MAK yang ditetapkan + kartu Perencanaan
 *   4 Memo Wadir 2 dan PPK     -> memo kedua pejabat + alokasi MAK
 *   5 PPBJ                     -> penyusunan paket (metode, penanggung jawab, vendor, dokumen pengadaan)
 *   6 Review PP/PPK            -> parameter paket + peninjau sesuai jalur nilai paket
 *   7 Kontrak/SPK, 8 Penerimaan, 9 Persetujuan bayar, 10 Realisasi pembayaran
 */
trait TampilTahapTracking
{
    /** Tampilkan halaman detail tahap ke-$nomor untuk pengajuan $id (404 bila tahap belum dimulai) */
    protected function tampilTahap(int $id, int $nomor, string $layoutRole, string $urlKembali, string $menuAktif)
    {
        $pengajuan = DataTracking::cari($id, request("paket"));
        abort_if($pengajuan === null || $nomor < 1 || $nomor > 10, 404);

        $state = $pengajuan['alur'][$nomor - 1]['state'];
        abort_if($state === 'menunggu', 404);

        $model = $pengajuan['model'];
        $paket = $nomor >= 5 ? (Alur::paketDipilih($model, request("paket")) ?? Alur::paketUtama($model)) : null;
        abort_if($nomor >= 6 && $paket === null, 404);

        $umum = [
            'pengajuan'  => $pengajuan,
            'tahap'      => $pengajuan['alur'][$nomor - 1],
            'urlKembali' => $urlKembali,
            'menuAktif'  => $menuAktif,
            'layoutRole' => $layoutRole,
        ];

        return match (true) {
            $nomor <= 3 => view('ppk.tracking.tahap.permohonan', $umum + DataTahap::permohonan($model, $nomor, $state)),
            $nomor === 4 => view('ppk.tracking.tahap.memo', $umum + DataTahap::memo($model) + ['tampilKeputusan' => true]),
            // Tahap 5 sebelum ada paket (PPBJ belum membentuk paket): tampilkan alokasi MAK yang menunggu dipaketkan
            $nomor === 5 => $paket
                ? view('ppk.tracking.tahap.ppbj', $umum + DataTahap::ppbj($paket))
                : view('ppk.tracking.tahap.memo', $umum + DataTahap::memo($model) + ['tampilKeputusan' => false]),
            $nomor === 6 => view('ppk.tracking.tahap.review', $umum + DataTahap::review($paket) + ['state' => $state]),
            $nomor === 7 => view('ppk.tracking.tahap.kontrak', $umum + ['kontrak' => DataTahap::kontrak($paket)]),
            $nomor === 8 => view('penerimaan.dokumentasi.show', $umum + ['penerimaan' => DataTahap::penerimaan($paket), 'bacaSaja' => true]),
            $nomor === 9 => ($bayar = self::paketBayar($paket->Id_pengadaan, $layoutRole))
                ? view('wadir2.pembayaran.show', $umum + [
                    'prefixRute' => $layoutRole,
                    'kartuKedua' => 'kartu_ppk',
                    'paket'      => $bayar,
                ])
                : view('ppk.tracking.tahap.kontrak', $umum + ['kontrak' => DataTahap::kontrak($paket)]),
            default => view('keuangan.pembayaran.show', $umum + ['pembayaran' => DataPenerimaan::cariPaket($paket->Id_pengadaan) ?? abort(404)]),
        };
    }

    /**
     * Data persetujuan pembayaran untuk tahap 9. Untuk Super Admin baris "Status Anda" dihapus
     * karena admin hanya memantau, bukan pihak yang memberi persetujuan.
     */
    private static function paketBayar(int $idPengadaan, string $layoutRole): ?array
    {
        $data = DataPembayaran::cari($idPengadaan, $layoutRole === 'ppk' ? 'ppk' : 'wadir2');
        if ($data && $layoutRole !== 'ppk') {
            $data['informasi'] = array_values(array_filter($data['informasi'], fn ($b) => $b[0] !== 'Status Anda'));
        }

        return $data;
    }
}
