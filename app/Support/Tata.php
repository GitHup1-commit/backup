<?php

namespace App\Support;

/** Pembantu tata letak tampilan bersama */
class Tata
{
    /** Kelas grid kartu ringkasan agar kartu selalu terbentang dari ujung ke ujung sesuai jumlahnya */
    public static function gridKartu(int $jumlah): string
    {
        return match (true) {
            $jumlah <= 1 => '',
            $jumlah === 2 => 'sm:grid-cols-2',
            $jumlah === 3 => 'sm:grid-cols-3',
            $jumlah === 4 => 'sm:grid-cols-2 xl:grid-cols-4',
            default => 'sm:grid-cols-2 xl:grid-cols-5',
        };
    }
}
