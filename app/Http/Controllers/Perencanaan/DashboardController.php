<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Perencanaan\DataPerencanaan;
use Illuminate\Http\Request;
use App\Support\Alur;
use App\Http\Controllers\Concerns\FilterDaftar;

class DashboardController extends Controller
{
    use FilterDaftar;

    private const FILTER_STATUS = ['diproses', 'selesai', 'tinjauan'];


    /** Dashboard Perencanaan: kartu ringkasan dan daftar permohonan yang menunggu atau sudah ditetapkan MAK-nya. */
    public function index(Request $request)
    {
        $semua = DataPerencanaan::daftar();
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('perencanaan.dashboard', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'status' => 'diproses', 'label' => "Menunggu\nMAK"],
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'status' => 'tinjauan', 'label' => "Rancangan\nMAK"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => "MAK\nSelesai"],
                ['jumlah' => $semua->count(), 'status' => '', 'label' => "Total\nPermohonan"],
            ],
            'permohonan' => $daftar['baris'],
            'totalPermohonan' => $daftar['total'],
            'paginasi' => $daftar['paginasi'],
            'filter' => $daftar['filter'],
            'opsiFilter' => $daftar['opsi'],
        ]);
    }
}
