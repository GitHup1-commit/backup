<?php

namespace App\Http\Controllers\Ppk;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\TampilTahapTracking;
use App\Support\Ppk\DataTracking;
use Illuminate\Http\Request;

class TrackingController extends Controller
{
    use TampilTahapTracking;
    use \App\Http\Controllers\Concerns\FilterDaftar;

    /** Status yang boleh dipakai pada filter tabel Daftar Pengajuan */
    private const FILTER_STATUS = ['revisi', 'diproses', 'selesai', 'draft', 'ditolak', 'pembayaran', 'tahap-permohonan', 'tahap-pengadaan', 'tahap-dokumentasi', 'tahap-pembayaran'];


    /**
     * Dashboard Tracking PPK: kartu ringkasan dan tabel Daftar Pengajuan dengan pencarian, filter, dan paginasi (GET).
     */
    public function index(Request $request)
    {
        $semua = DataTracking::daftar();
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('ppk.tracking.index', [
            'ringkasan' => [
                ['jumlah' => $semua->where('tahap', '<=', 5)->count(), 'status' => 'tahap-permohonan', 'label' => 'Permohonan'],
                ['jumlah' => $semua->whereIn('tahap', [6, 7])->count(), 'status' => 'tahap-pengadaan', 'label' => 'Pengadaan'],
                ['jumlah' => $semua->where('tahap', 8)->count(), 'status' => 'tahap-dokumentasi', 'label' => "Dokumentasi\nBukti"],
                ['jumlah' => $semua->whereIn('tahap', [9, 10])->count(), 'status' => 'tahap-pembayaran', 'label' => 'Pembayaran'],
            ],
            'pengajuan'      => $daftar['baris'],
            'totalPengajuan' => $daftar['total'],
            'paginasi'       => $daftar['paginasi'],
            'filter'         => $daftar['filter'],
            'opsiFilter'     => $daftar['opsi'],
        ]);
    }

    /** Detail Tracking: informasi pengadaan (kiri) dan alur perjalanan 10 tahap (kanan) */
    public function show(int $id)
    {
        $pengajuan = DataTracking::cari($id, request("paket"));
        abort_if($pengajuan === null, 404);

        return view('ppk.tracking.show', ['pengajuan' => $pengajuan]);
    }

    /** Detail satu tahap pada Alur Perjalanan (logika bersama PPK dan Super Admin ada di trait TampilTahapTracking) */
    public function tahap(int $id, int $nomor)
    {
        return $this->tampilTahap($id, $nomor, 'ppk', route('ppk.tracking.show', $id), 'tracking');
    }
}
