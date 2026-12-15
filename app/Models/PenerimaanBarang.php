<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaanBarang extends Model
{
    protected $table = 'penerimaan_barang';
    protected $primaryKey = 'Id_penerimaan';
    public $timestamps = false;

    protected $fillable = [
        'Id_pengadaan',
        'Id_user_perlengkapan',
        'Status_terima',
        'Bukti_terima',
        'Tanggal_terima',
        'Nama_penerima',
        'Unit_penerima',
        'Catatan_terima',
        'Tanda_tangan',
        'Nomor_penerimaan',
        'Dicatat_pada',
    ];

    protected $casts = [
        'Tanggal_terima' => 'date',
        'Dicatat_pada' => 'datetime',
    ];

    /** Relasi BelongsTo: paket pengadaan (satu Pengadaan). */
    public function pengadaan(): BelongsTo
    {
        return $this->belongsTo(Pengadaan::class, 'Id_pengadaan', 'Id_pengadaan');
    }

    /** Relasi BelongsTo: petugas yang ditugaskan (satu User). */
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'Id_user_perlengkapan', 'Id_user');
    }
}
