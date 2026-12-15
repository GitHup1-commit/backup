
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jalankan migrasi: create alokasi mak table. */
    public function up(): void
    {
        Schema::create('alokasi_mak', function (Blueprint $table) {
            $table->bigIncrements('Id_alokasi');

            $table->unsignedBigInteger('Id_pengajuan');
            $table->unsignedBigInteger('Id_MAK')->nullable();

            $table->unsignedSmallInteger('Urutan_alokasi');
            $table->decimal('Nominal_alokasi', 15, 2);

            $table->foreign('Id_pengajuan')
                ->references('Id_pengajuan')
                ->on('pengajuan_surat');

            $table->foreign('Id_MAK')
                ->references('Id_MAK')
                ->on('mak');

            $table->unique(
                ['Id_pengajuan', 'Urutan_alokasi'],
                'alokasi_mak_pengajuan_urutan_unique'
            );
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "create alokasi mak table". */
    public function down(): void
    {
        Schema::dropIfExists('alokasi_mak');
    }
};
