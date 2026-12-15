<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pilihan dropdown yang sebelumnya tertulis langsung di kode kini disimpan di master Referensi
 * agar bisa ditambah/diubah/dinonaktifkan Super Admin (menu Referensi).
 */
return new class extends Migration
{
    private const DATA = [
        'Jenis Dokumen Kontrak' => ['Surat Kontrak', 'SPK', 'Surat Pesanan', 'Kwitansi'],
        'Jenis Dokumen Pembayaran' => ['Invoice', 'Kuitansi', 'BAST', 'Surat Jalan', 'Dokumen Pendukung'],
        'Kategori Dokumen' => ['KAK', 'RAB', 'Spesifikasi', 'Dokumen Pendukung', 'Foto Barang', 'Dokumen Serah Terima', 'Bukti Transfer'],
    ];

    /** Jalankan migrasi: referensi dropdown tambahan. */
    public function up(): void
    {
        foreach (self::DATA as $kategori => $nilai) {
            foreach ($nilai as $n) {
                if (! DB::table('referensi')->where('Kategori', $kategori)->where('Nilai', $n)->exists()) {
                    DB::table('referensi')->insert(['Kategori' => $kategori, 'Nilai' => $n, 'Aktif' => true, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    /** Batalkan migrasi: kembalikan perubahan "referensi dropdown tambahan". */
    public function down(): void
    {
        DB::table('referensi')->whereIn('Kategori', array_keys(self::DATA))->delete();
    }
};
