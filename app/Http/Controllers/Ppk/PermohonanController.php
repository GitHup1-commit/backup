<?php

namespace App\Http\Controllers\Ppk;

use App\Http\Controllers\Wadir2\PermohonanController as PermohonanWadir2;

/** Detail & persetujuan awal permohonan oleh PPK: logika sama dengan Wadir 2, tahapan "PPK". */
class PermohonanController extends PermohonanWadir2
{
    protected string $prefixRute = 'ppk';

    protected string $tahapan = 'PPK';
}
