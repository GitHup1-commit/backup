<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\KelolaNotifikasi;
use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    use KelolaNotifikasi;

    /** Prefiks nama rute role ini, dipakai trait KelolaNotifikasi untuk tampilan dan tautan. */
    protected function prefixRute(): string
    {
        return 'ppbj';
    }

    /** Halaman yang dibuka saat notifikasi tanpa tautan tersimpan diklik (detail data terkait atau dashboard). */
    protected function urlDetail(object $notifikasi): string
    {
        if ($notifikasi->pengadaan_id) {
            return route(
                'ppbj.pengadaan.show',
                $notifikasi->pengadaan_id
            );
        }

        return route('ppbj.dashboard');
    }
}
