
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_alokasi')
                ->nullable();

            $table->index(
                'Id_alokasi',
                'pengadaan_id_alokasi_index'
            );

            $table->foreign(
                'Id_alokasi',
                'pengadaan_id_alokasi_foreign'
            )
                ->references('Id_alokasi')
                ->on('alokasi_mak');
        });
    }

    public function down(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            $table->dropForeign(
                'pengadaan_id_alokasi_foreign'
            );

            $table->dropIndex(
                'pengadaan_id_alokasi_index'
            );

            $table->dropColumn('Id_alokasi');
        });
    }
};
