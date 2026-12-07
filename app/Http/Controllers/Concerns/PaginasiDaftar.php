<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Pencarian (nomor surat / judul), filter status, bulan, unit, dan paginasi (GET) untuk tabel daftar dashboard.
 * Dipakai bersama oleh ketiga dashboard PPBJ (Dashboard, Kontrak & SPK, Pembayaran).
 */
trait PaginasiDaftar
{
    use FilterDaftar;

    /** Mengembalikan [baris halaman ini, total, paginasi, filter, opsiFilter] siap dikirim ke view */
    protected function paginasiDaftar(Request $request, Collection $semua, array $statusBoleh): array
    {
        $hasil = $this->saringDaftar($request, $semua, $statusBoleh);

        return [
            'baris' => $hasil['baris'],
            'total' => $hasil['total'],
            'paginasi' => $hasil['paginasi'],
            'filter' => $hasil['filter'],
            'opsiFilter' => $hasil['opsi'],
        ];
    }
}
