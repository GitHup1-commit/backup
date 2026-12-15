<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Melengkapi struktur data untuk seluruh alur SIMPATIK-PBJ:
 *  - tautan detail pada notifikasi,
 *  - data kontrak/SPK dan penanggung jawab PPBJ pada pengadaan,
 *  - perintah bayar dan realisasi pada pembayaran,
 *  - data penerima dan tanda tangan digital pada penerimaan barang,
 *  - profil & preferensi pengguna,
 *  - tabel log aktivitas (audit) dan master referensi (jenis anggaran, jenis & metode pengadaan).
 */
return new class extends Migration
{
    /** Jalankan migrasi: lengkapi alur simpatik pbj. */
    public function up(): void
    {
        Schema::table('notifikasi', function (Blueprint $table) {
            $table->string('Tautan', 500)->nullable();
        });

        Schema::table('pengadaan', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_user_ppbj')->nullable();
            $table->string('Nomor_kontrak')->nullable();
            $table->string('Jenis_dokumen_kontrak', 50)->nullable();
            $table->date('Tanggal_terbit_kontrak')->nullable();
            $table->string('Status_kontrak', 50)->nullable();
            $table->timestamp('Dibuat_pada')->nullable();
            $table->timestamp('Diperbarui_pada')->nullable();

            $table->foreign('Id_user_ppbj')->references('Id_user')->on('users')->nullOnDelete();
        });

        Schema::table('pembayaran', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_user_keuangan')->nullable()->change();
            $table->date('Tanggal_bayar')->nullable()->change();

            $table->unsignedBigInteger('Id_user_ppbj')->nullable();
            $table->timestamp('Tanggal_kirim_dokumen')->nullable();
            $table->string('Nomor_perintah')->nullable();
            $table->timestamp('Tanggal_perintah')->nullable();
            $table->string('Nomor_referensi')->nullable();
            $table->text('Catatan_bayar')->nullable();
            $table->timestamp('Selesai_pada')->nullable();

            $table->foreign('Id_user_ppbj')->references('Id_user')->on('users')->nullOnDelete();
        });

        Schema::table('penerimaan_barang', function (Blueprint $table) {
            $table->string('Bukti_terima')->nullable()->change();
            $table->string('Nama_penerima')->nullable();
            $table->string('Unit_penerima')->nullable();
            $table->text('Catatan_terima')->nullable();
            $table->string('Tanda_tangan')->nullable();
            $table->string('Nomor_penerimaan')->nullable();
            $table->timestamp('Dicatat_pada')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('Telepon', 30)->nullable();
            $table->string('Jabatan')->nullable();
            $table->string('Foto_profil')->nullable();
            $table->boolean('Notif_reminder')->default(true);
            $table->boolean('Notif_ringkasan')->default(true);
            $table->timestamp('Terakhir_login')->nullable();
            $table->timestamp('Password_diubah_pada')->nullable();
        });

        Schema::create('log_aktivitas', function (Blueprint $table) {
            $table->bigIncrements('Id_log');
            $table->unsignedBigInteger('Id_user')->nullable();
            $table->unsignedBigInteger('Id_pengajuan')->nullable();
            $table->unsignedBigInteger('Id_pengadaan')->nullable();
            $table->string('Modul', 50);
            $table->string('Aksi', 100);
            $table->text('Keterangan')->nullable();
            $table->string('Ip_address', 45)->nullable();
            $table->timestamp('Waktu')->useCurrent();

            $table->foreign('Id_user')->references('Id_user')->on('users')->nullOnDelete();
            $table->foreign('Id_pengajuan')->references('Id_pengajuan')->on('pengajuan_surat')->nullOnDelete();
            $table->foreign('Id_pengadaan')->references('Id_pengadaan')->on('pengadaan')->nullOnDelete();
            $table->index('Waktu');
        });

        Schema::create('referensi', function (Blueprint $table) {
            $table->bigIncrements('Id_referensi');
            $table->string('Kategori', 50);
            $table->string('Nilai');
            $table->boolean('Aktif')->default(true);
            $table->timestamps();

            $table->unique(['Kategori', 'Nilai']);
        });

        // Nilai bawaan master referensi.
        $sekarang = now();
        $bawaan = [
            'Jenis Anggaran' => ['Rupiah Murni', 'PNBP', 'BLU', 'Hibah'],
            'Jenis Pengadaan' => ['Barang', 'Jasa', 'Konstruksi'],
            'Metode Pengadaan' => ['Pengadaan Langsung', 'E-Purchasing (Inaproc)', 'SPSE', 'Tender', 'Non-Tender'],
        ];

        foreach ($bawaan as $kategori => $nilai) {
            foreach ($nilai as $isi) {
                DB::table('referensi')->insert([
                    'Kategori' => $kategori,
                    'Nilai' => $isi,
                    'Aktif' => true,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }
        }
    }

    /** Batalkan migrasi: kembalikan perubahan "lengkapi alur simpatik pbj". */
    public function down(): void
    {
        Schema::dropIfExists('referensi');
        Schema::dropIfExists('log_aktivitas');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['Telepon', 'Jabatan', 'Foto_profil', 'Notif_reminder', 'Notif_ringkasan', 'Terakhir_login', 'Password_diubah_pada']);
        });

        Schema::table('penerimaan_barang', function (Blueprint $table) {
            $table->dropColumn(['Nama_penerima', 'Unit_penerima', 'Catatan_terima', 'Tanda_tangan', 'Nomor_penerimaan', 'Dicatat_pada']);
        });

        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropForeign(['Id_user_ppbj']);
            $table->dropColumn(['Id_user_ppbj', 'Tanggal_kirim_dokumen', 'Nomor_perintah', 'Tanggal_perintah', 'Nomor_referensi', 'Catatan_bayar', 'Selesai_pada']);
        });

        Schema::table('pengadaan', function (Blueprint $table) {
            $table->dropForeign(['Id_user_ppbj']);
            $table->dropColumn(['Id_user_ppbj', 'Nomor_kontrak', 'Jenis_dokumen_kontrak', 'Tanggal_terbit_kontrak', 'Status_kontrak', 'Dibuat_pada', 'Diperbarui_pada']);
        });

        Schema::table('notifikasi', function (Blueprint $table) {
            $table->dropColumn('Tautan');
        });
    }
};
