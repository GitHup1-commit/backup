<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Membaca filter ?status=a,b (dari dropdown atau kartu ringkasan yang diklik) */
class FilterStatus
{
    /** Status terpilih yang termasuk dalam daftar status yang diizinkan */
    public static function dipilih(Request $request, array $statusBoleh): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string) $request->query('status', ''))),
            fn ($s) => in_array($s, $statusBoleh, true)
        )));
    }
}
