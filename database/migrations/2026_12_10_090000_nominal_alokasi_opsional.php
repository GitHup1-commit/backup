<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Split MAK tidak lagi membagi nominal: Perencanaan hanya memilih MAK.
 * Batas anggaran memakai nilai permohonan (input User Unit), sehingga Nominal_alokasi menjadi opsional.
 */
return new class extends Migration
{
    /** Jalankan migrasi: nominal alokasi opsional. */
    public function up(): void
    {
        Schema::table('alokasi_mak', function (Blueprint $table) {
            $table->decimal('Nominal_alokasi', 15, 2)->nullable()->change();
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "nominal alokasi opsional". */
    public function down(): void
    {
        Schema::table('alokasi_mak', function (Blueprint $table) {
            $table->decimal('Nominal_alokasi', 15, 2)->default(0)->nullable(false)->change();
        });
    }
};
