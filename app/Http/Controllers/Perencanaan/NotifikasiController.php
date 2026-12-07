<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Concerns\KelolaNotifikasi;
use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    use KelolaNotifikasi;

    protected function prefixRute(): string
    {
        return 'perencanaan';
    }

    protected function urlDetail(object $notifikasi): string
    {
        if ($notifikasi->permohonan_id) {
            return route('perencanaan.permohonan.show', $notifikasi->permohonan_id);
        }

        return route('perencanaan.dashboard');
    }
}
