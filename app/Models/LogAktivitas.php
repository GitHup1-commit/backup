<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak audit seluruh aktivitas penting di sistem (FR-06). */
class LogAktivitas extends Model
{
    protected $table = 'log_aktivitas';
    protected $primaryKey = 'Id_log';
    public $timestamps = false;

    protected $fillable = [
        'Id_user',
        'Id_pengajuan',
        'Id_pengadaan',
        'Modul',
        'Aksi',
        'Keterangan',
        'Ip_address',
        'Waktu',
    ];

    protected $casts = [
        'Waktu' => 'datetime',
    ];

    /** Relasi BelongsTo: pengguna pelaku (satu User). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'Id_user', 'Id_user');
    }

    /** Relasi BelongsTo: permohonan asal (satu PengajuanSurat). */
    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanSurat::class, 'Id_pengajuan', 'Id_pengajuan');
    }

    /** Relasi BelongsTo: paket pengadaan (satu Pengadaan). */
    public function pengadaan(): BelongsTo
    {
        return $this->belongsTo(Pengadaan::class, 'Id_pengadaan', 'Id_pengadaan');
    }
}
