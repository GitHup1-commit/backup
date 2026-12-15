<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $primaryKey = 'Id_notifikasi';

    protected $fillable = [
        'Id_user',
        'Id_pengajuan',
        'Id_pengadaan',
        'Kategori',
        'Judul',
        'Pesan',
        'Icon',
        'Dibaca_pada',
        'Tautan',
    ];

    protected $casts = [
        'Dibaca_pada' => 'datetime',
    ];

    /** Relasi BelongsTo: pengguna penerima (satu User). */
    public function penerima(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user',
            'Id_user'
        );
    }

    /** Relasi BelongsTo: permohonan asal (satu PengajuanSurat). */
    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(
            PengajuanSurat::class,
            'Id_pengajuan',
            'Id_pengajuan'
        );
    }

    /** Relasi BelongsTo: paket pengadaan (satu Pengadaan). */
    public function pengadaan(): BelongsTo
    {
        return $this->belongsTo(
            Pengadaan::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }
}
