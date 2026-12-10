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
 * Tahap 6-10 memakai paket pengadaan yang mewakili pengajuan (paket paling lambat).
 */
trait TampilTahapTracking
{
    protected function tampilTahap(int $id, int $nomor, string $layoutRole, string $urlKembali, string $menuAktif)
    {
        $pengajuan = DataTracking::cari($id, request("paket"));
        abort_if($pengajuan === null || $nomor < 1 || $nomor > 10, 404);

        $state = $pengajuan['alur'][$nomor - 1]['state'];
        abort_if($state === 'menunggu', 404);

        $model = $pengajuan['model'];
        $paket = $nomor >= 6 ? (Alur::paketDipilih($model, request("paket")) ?? Alur::paketUtama($model)) : null;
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
            $nomor <= 5 => view('ppk.tracking.tahap.memo', $umum + DataTahap::memo($model) + ['tampilKeputusan' => $nomor === 5]),
            $nomor === 6 => view('ppk.tracking.tahap.review', $umum + DataTahap::review($paket) + ['state' => $state]),
            $nomor === 7 => view('ppk.tracking.tahap.kontrak', $umum + ['kontrak' => DataTahap::kontrak($paket)]),
            $nomor === 8 => view('penerimaan.dokumentasi.show', $umum + ['penerimaan' => DataTahap::penerimaan($paket), 'bacaSaja' => true]),
            $nomor === 9 => DataPembayaran::cari($paket->Id_pengadaan, $layoutRole === 'ppk' ? 'ppk' : 'wadir2')
                ? view('wadir2.pembayaran.show', $umum + [
                    'prefixRute' => $layoutRole,
                    'kartuKedua' => 'kartu_ppk',
                    'paket'      => DataPembayaran::cari($paket->Id_pengadaan, $layoutRole === 'ppk' ? 'ppk' : 'wadir2'),
                ])
                : view('ppk.tracking.tahap.kontrak', $umum + ['kontrak' => DataTahap::kontrak($paket)]),
            default => view('keuangan.pembayaran.show', $umum + ['pembayaran' => DataPenerimaan::cari($paket->Id_pengadaan) ?? abort(404)]),
        };
    }
}
