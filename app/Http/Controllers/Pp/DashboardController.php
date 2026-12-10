<?php

namespace App\Http\Controllers\Pp;

use App\Http\Controllers\Controller;
use App\Support\Pp\DataPengadaan;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use \App\Http\Controllers\Concerns\FilterDaftar;

    /** Peran reviewer (pp | ppk) dan view dashboard */
    protected string $peran = 'pp';

    protected string $view = 'pp.dashboard';

    /** Status yang boleh dipakai pada filter tabel Daftar Permohonan */
    protected const FILTER_STATUS = ['diproses', 'selesai', 'tinjauan', 'ditolak'];


    /**
     * Dashboard PP: kartu ringkasan dan tabel Daftar Permohonan dengan pencarian, filter, dan paginasi (GET).
     */
    public function index(Request $request)
    {
        $semua = DataPengadaan::semua($this->peran);
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view($this->view, [
            'ringkasan' => [
                ['jumlah' => $semua->count(), 'status' => '', 'label' => "Dokumen\nDitugaskan"],
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'status' => 'diproses', 'label' => "Menunggu\nReview / TTD"],
                ['jumlah' => $semua->where('status', 'ditolak')->count(), 'status' => 'ditolak', 'label' => "Perlu\nDirevisi"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => "Selesai\nTinjauan"],
            ],
            'permohonan'      => $daftar['baris'],
            'totalPermohonan' => $daftar['total'],
            'paginasi'        => $daftar['paginasi'],
            'filter'          => $daftar['filter'],
            'opsiFilter'      => $daftar['opsi'],
        ]);
    }
}
