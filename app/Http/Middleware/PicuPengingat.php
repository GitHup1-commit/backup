<?php

namespace App\Http\Middleware;

use App\Support\Pengingat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memicu pemrosesan pengingat H-2 paling sering sekali per 15 menit ketika ada pengguna yang membuka aplikasi,
 * sehingga pop-up pengingat tetap muncul walaupun penjadwal (cron) server belum diaktifkan.
 */
class PicuPengingat
{
    /** Picu pemeriksaan pengingat H-2 paling sering sekali per 15 menit saat ada permintaan GET dari pengguna login (cadangan bila scheduler tidak berjalan). */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && $request->isMethod('GET') && Cache::add('pengingat-h2-diproses', true, now()->addMinutes(15))) {
            try {
                Pengingat::proses();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $next($request);
    }
}
