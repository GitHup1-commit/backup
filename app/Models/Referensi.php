<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Master referensi: Jenis Anggaran, Jenis Pengadaan, Metode Pengadaan (FR-05). */
class Referensi extends Model
{
    public const KATEGORI = ['Jenis Anggaran', 'Jenis Pengadaan', 'Metode Pengadaan'];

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
            ->all();
    }
}
