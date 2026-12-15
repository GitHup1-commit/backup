
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jalankan migrasi: add revision versions to simpatik pbj tables. */
    public function up(): void
    {
        Schema::table('pengajuan_surat', function (Blueprint $table) {
            $table->unsignedInteger('Versi_pengajuan')->default(1);
        });

        Schema::table('pengadaan', function (Blueprint $table) {
            $table->unsignedInteger('Versi_pengadaan')->default(1);
        });

        Schema::table('riwayat_approval', function (Blueprint $table) {
            $table->unsignedInteger('Versi_pengajuan')->nullable();
            $table->unsignedInteger('Versi_pengadaan')->nullable();
        });

        // Riwayat lama tetap dianggap sebagai versi pertama.
        DB::table('riwayat_approval')
            ->whereNotNull('Id_pengajuan')
            ->update(['Versi_pengajuan' => 1]);

        DB::table('riwayat_approval')
            ->whereNotNull('Id_pengadaan')
            ->update(['Versi_pengadaan' => 1]);
    }

    /** Batalkan migrasi: kembalikan perubahan "add revision versions to simpatik pbj tables". */
    public function down(): void
    {
        Schema::table('riwayat_approval', function (Blueprint $table) {
            $table->dropColumn([
                'Versi_pengajuan',
                'Versi_pengadaan',
            ]);
        });

        Schema::table('pengadaan', function (Blueprint $table) {
            $table->dropColumn('Versi_pengadaan');
        });

        Schema::table('pengajuan_surat', function (Blueprint $table) {
            $table->dropColumn('Versi_pengajuan');
        });
    }
};