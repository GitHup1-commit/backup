<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - pengadaan.Nomor_pengadaan : nomor urut pengadaan (angka) yang diisi otomatis saat kontrak/SPK diunggah
 */
return new class extends Migration
{
    /** Jalankan migrasi: tambah nomor pengadaan bruto netto. */
    public function up(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            if (! Schema::hasColumn('pengadaan', 'Nomor_pengadaan')) {
                $table->string('Nomor_pengadaan', 20)->nullable()->unique();
            }
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "tambah nomor pengadaan bruto netto". */
    public function down(): void
    {
        Schema::table('pengadaan', fn (Blueprint $t) => $t->dropColumn('Nomor_pengadaan'));
    }
};
