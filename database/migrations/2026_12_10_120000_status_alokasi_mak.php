<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status alokasi MAK: null = dipakai (normal), 'Tidak Dipakai' = ditandai PPBJ/Admin tidak dibuatkan paket,
 * sehingga permohonan tetap bisa selesai walau MAK tersebut tidak punya paket.
 */
return new class extends Migration
{
    /** Jalankan migrasi: status alokasi mak. */
    public function up(): void
    {
        Schema::table('alokasi_mak', function (Blueprint $table) {
            $table->string('Status_alokasi', 30)->nullable();
            $table->text('Catatan_alokasi')->nullable();
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "status alokasi mak". */
    public function down(): void
    {
        Schema::table('alokasi_mak', function (Blueprint $table) {
            $table->dropColumn(['Status_alokasi', 'Catatan_alokasi']);
        });
    }
};
