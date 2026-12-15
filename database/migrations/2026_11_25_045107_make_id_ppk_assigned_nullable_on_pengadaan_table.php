<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jalankan migrasi: make id ppk assigned nullable on pengadaan table. */
    public function up(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_PPK_assigned')
                ->nullable()
                ->change();
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "make id ppk assigned nullable on pengadaan table". */
    public function down(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_PPK_assigned')
                ->nullable(false)
                ->change();
        });
    }
};