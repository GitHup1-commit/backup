<?php

namespace App\Http\Controllers\Penerimaan;

use App\Http\Controllers\Controller;
use App\Support\Penerimaan\DataDokumentasi;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use \App\Http\Controllers\Concerns\FilterDaftar;

    /** Status yang boleh dipakai pada filter tabel Daftar Penerimaan */
    private const FILTER_STATUS = ['dijalankan', 'selesai'];


    /**
     * Dashboard Penerimaan: tiga kartu ringkasan dan tabel Daftar Penerimaan dengan pencarian, filter, dan paginasi (GET).
     */
    public function index(Request $request)
    {
        $semua = DataDokumentasi::semua();
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('penerimaan.dashboard', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'dijalankan')->count(), 'status' => 'dijalankan', 'label' => "Menunggu\nPenerimaan"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => "Penerimaan\nSelesai"],
                ['jumlah' => $semua->count(), 'status' => '', 'label' => "Total\nPenerimaan"],
            ],
            'penerimaan'      => $daftar['baris'],
            'totalPenerimaan' => $daftar['total'],
            'paginasi'        => $daftar['paginasi'],
            'filter'          => $daftar['filter'],
            'opsiFilter'      => $daftar['opsi'],
        ]);
    }
}
