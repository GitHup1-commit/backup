<?php

namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Controller;
use App\Support\Keuangan\DataPenerimaan;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use \App\Http\Controllers\Concerns\FilterDaftar;

    /** Status yang boleh dipakai pada filter tabel Daftar Penerimaan */
    private const FILTER_STATUS = ['diproses', 'selesai'];


    /**
     * Dashboard Keuangan: dua kartu ringkasan dan tabel Daftar Penerimaan dengan pencarian, filter, dan paginasi (GET).
     */
    public function index(Request $request)
    {
        $semua = DataPenerimaan::semua();
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('keuangan.dashboard', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'status' => 'diproses', 'label' => "Menunggu\nPembayaran"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => "Pembayaran\nselesai"],
            ],
            'permohonan'      => $daftar['baris'],
            'totalPermohonan' => $daftar['total'],
            'paginasi'        => $daftar['paginasi'],
            'filter'          => $daftar['filter'],
            'opsiFilter'      => $daftar['opsi'],
        ]);
    }
}
