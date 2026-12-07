<?php

namespace App\Http\Controllers\Pp;

use App\Http\Controllers\Concerns\KelolaNotifikasi;
use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    use KelolaNotifikasi;

    protected function prefixRute(): string
    {
        return 'pp';
    }

    protected function urlDetail(object $notifikasi): string
    {
        if ($notifikasi->pengadaan_id) {
            return route('pp.pengadaan.show', $notifikasi->pengadaan_id);
        }

        return route('pp.dashboard');
    }
}
