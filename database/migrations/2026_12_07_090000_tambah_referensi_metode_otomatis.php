<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Opsi tambahan untuk metode pengadaan otomatis: jenis "Jasa Konsultansi" dan metode "Seleksi". */
return new class extends Migration
{
    private array $data = [
        ['Jenis Pengadaan', 'Jasa Konsultansi'],
        ['Metode Pengadaan', 'Seleksi'],
    ];

    public function up(): void
    {
        foreach ($this->data as [$kategori, $nilai]) {
            DB::table('referensi')->insertOrIgnore([
                'Kategori' => $kategori,
                'Nilai' => $nilai,
                'Aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->data as [$kategori, $nilai]) {
            DB::table('referensi')->where('Kategori', $kategori)->where('Nilai', $nilai)->delete();
        }
    }
};
