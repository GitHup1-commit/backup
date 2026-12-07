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


    public function index(Request $request)
    {
        $semua = DataPerencanaan::daftar();
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('perencanaan.dashboard', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'label' => "Menunggu\nMAK"],
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'label' => "Rancangan\nMAK"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'label' => "MAK\nSelesai"],
                ['jumlah' => PengajuanSurat::whereIn('Status_surat', [Alur::REVISI, Alur::DITOLAK])->count(), 'label' => "Revisi /\nDitolak"],
            ],
            'permohonan' => $daftar['baris'],
            'totalPermohonan' => $daftar['total'],
            'paginasi' => $daftar['paginasi'],
            'filter' => $daftar['filter'],
            'opsiFilter' => $daftar['opsi'],
        ]);
    }
}
