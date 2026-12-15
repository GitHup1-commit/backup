<?php

namespace App\Http\Controllers\Penerimaan;

use App\Http\Controllers\Concerns\KelolaNotifikasi;
use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    use KelolaNotifikasi;

    /** Prefiks nama rute role ini, dipakai trait KelolaNotifikasi untuk tampilan dan tautan. */
    protected function prefixRute(): string
    {
        return 'penerimaan';
    }

    /** Halaman yang dibuka saat notifikasi tanpa tautan tersimpan diklik (detail data terkait atau dashboard). */
    protected function urlDetail(object $notifikasi): string
    {
        if ($notifikasi->pengadaan_id) {
            return route('penerimaan.dokumentasi.show', $notifikasi->pengadaan_id);
        }

        return route('penerimaan.dashboard');
    }
}
