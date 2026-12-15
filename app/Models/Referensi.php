<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Master referensi (FR-05): semua pilihan dropdown yang dapat dikelola Super Admin
 * (Jenis Anggaran, Jenis Pengadaan, Metode Pengadaan, jenis dokumen kontrak/pembayaran, kategori dokumen).
 */
class Referensi extends Model
{
    public const KATEGORI = ['Jenis Anggaran', 'Jenis Pengadaan', 'Metode Pengadaan', 'Jenis Dokumen Kontrak', 'Jenis Dokumen Pembayaran', 'Kategori Dokumen'];

    /** Nilai cadangan bila kategori belum diisi di database (mis. database lama sebelum migrasi) */
    public const BAWAAN = [
        'Jenis Dokumen Kontrak' => ['Surat Kontrak', 'SPK', 'Surat Pesanan', 'Kwitansi'],
        'Jenis Dokumen Pembayaran' => ['Invoice', 'Kuitansi', 'BAST', 'Surat Jalan', 'Dokumen Pendukung'],
        'Kategori Dokumen' => ['KAK', 'RAB', 'Spesifikasi', 'Dokumen Pendukung', 'Foto Barang', 'Dokumen Serah Terima', 'Bukti Transfer'],
    ];

    protected $table = 'referensi';
    protected $primaryKey = 'Id_referensi';

    protected $fillable = ['Kategori', 'Nilai', 'Aktif'];

    protected $casts = ['Aktif' => 'boolean'];

    /** Nilai aktif satu kategori, urut abjad. */
    public static function opsi(string $kategori): array
    {
        return static::query()
            ->where('Kategori', $kategori)
            ->where('Aktif', true)
            ->orderBy('Id_referensi')
            ->pluck('Nilai')
            ->all() ?: (self::BAWAAN[$kategori] ?? []);
    }

    /**
     * Semua nilai yang PERNAH dipakai satu kategori (aktif maupun nonaktif, ditambah bawaan).
     * Dipakai untuk mencari dokumen lama agar tetap tampil walau pilihannya sudah dinonaktifkan.
     */
    public static function semuaNilai(string $kategori): array
    {
        return collect(self::BAWAAN[$kategori] ?? [])
            ->merge(static::query()->where('Kategori', $kategori)->pluck('Nilai'))
            ->unique()->values()->all();
    }
}
