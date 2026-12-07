<?php

namespace App\Http\Controllers\Penerimaan;

use App\Http\Controllers\Concerns\KelolaNotifikasi;
use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    use KelolaNotifikasi;

    protected function prefixRute(): string
    {
        return 'penerimaan';
    }

    protected function urlDetail(object $notifikasi): string
    {
        if ($notifikasi->pengadaan_id) {
            return route('penerimaan.dokumentasi.show', $notifikasi->pengadaan_id);
        }

        return route('penerimaan.dashboard');
    }
}
