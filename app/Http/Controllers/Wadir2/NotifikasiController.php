<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Concerns\KelolaNotifikasi;
use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    use KelolaNotifikasi;

    /** Prefiks nama rute role ini, dipakai trait KelolaNotifikasi untuk tampilan dan tautan. */
    protected function prefixRute(): string
    {
        return 'wadir2';
    }

    /** Halaman yang dibuka saat notifikasi tanpa tautan tersimpan diklik (detail data terkait atau dashboard). */
    protected function urlDetail(object $notifikasi): string
    {
        if ($notifikasi->permohonan_id) {
            return route(
                'wadir2.permohonan.show',
                $notifikasi->permohonan_id
            );
        }

        return route('wadir2.dashboard');
    }
}
