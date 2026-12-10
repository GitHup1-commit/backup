<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Support\Ppbj\DataPpbj;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use PaginasiDaftar;

    /** Dashboard PPBJ: daftar paket pengadaan (metode, review, posisi proses) */
    public function index(Request $request)
    {
        $semua = DataPpbj::pengadaan();
        $daftar = $this->paginasiDaftar($request, $semua, ['diproses', 'revisi', 'selesai', 'tinjauan']);

        return view('ppbj.dashboard', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'status' => 'diproses', 'label' => "Perlu\nDilengkapi"],
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'status' => 'tinjauan', 'label' => "Dalam\nTinjauan"],
                ['jumlah' => $semua->where('status', 'revisi')->count(), 'status' => 'revisi', 'label' => "Perlu\nDirevisi"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => "Lolos\nTinjauan"],
            ],
        ] + $daftar);
    }
}
