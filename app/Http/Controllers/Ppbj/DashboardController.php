<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Support\Alur;
use App\Support\Ppbj\DataPpbj;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use PaginasiDaftar;

    /** Dashboard PPBJ: 4 kartu ringkasan + tabel Daftar Permohonan (paket pengadaan) dengan pencarian, filter, dan paginasi (GET). */
    public function index(Request $request)
    {
        $semua = DataPpbj::pengadaan();
        $daftar = $this->paginasiDaftar($request, $semua, ['diproses', 'revisi', 'selesai', 'tinjauan']);

        return view('ppbj.dashboard', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'label' => "Menunggu\nTinjauan"],
                ['jumlah' => DataPpbj::kontrak()->where('status', 'diproses')->count(), 'label' => "Kontrak\nAktif"],
                ['jumlah' => $semua->where('status', 'revisi')->count(), 'label' => "Perlu\nDirevisi"],
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'label' => "Perlu\nDilengkapi"],
            ],
        ] + $daftar + PaketPengadaanController::data());
    }
}
