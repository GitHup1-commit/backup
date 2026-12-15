
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jalankan migrasi: create units table and add id unit to users table. */
    public function up(): void
    {
        // 1. Membuat tabel master Unit.
        Schema::create('units', function (Blueprint $table) {
            $table->bigIncrements('Id_unit');
            $table->string('Nama_unit')->unique();
            $table->timestamps();
        });

        // 2. Menambahkan relasi Unit pada tabel users.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_unit')->nullable();

            $table->foreign('Id_unit')
                ->references('Id_unit')
                ->on('units')
                ->nullOnDelete();
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "create units table and add id unit to users table". */
    public function down(): void
    {
        // Menghapus relasi dan kolom Id_unit dari users.
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['Id_unit']);
            $table->dropColumn('Id_unit');
        });

        // Menghapus tabel units.
        Schema::dropIfExists('units');
    }
};
