<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlokasiMak extends Model
{
    protected $table = 'alokasi_mak';

    protected $primaryKey = 'Id_alokasi';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = false;

    protected $fillable = [
        'Id_pengajuan',
        'Id_MAK',
        'Urutan_alokasi',
        'Nominal_alokasi',
        'Status_alokasi',
        'Catatan_alokasi',
    ];

    public const TIDAK_DIPAKAI = 'Tidak Dipakai';

    /** True bila MAK ini ditandai PPBJ tidak dipakai (tidak dibuatkan paket). */
    public function tidakDipakai(): bool
    {
        return $this->Status_alokasi === self::TIDAK_DIPAKAI;
    }

    protected $casts = [
        'Urutan_alokasi' => 'integer',
        'Nominal_alokasi' => 'decimal:2',
    ];

    // Relasi ke pengajuan surat.
    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(
            PengajuanSurat::class,
            'Id_pengajuan',
            'Id_pengajuan'
        );
    }

    // Relasi ke MAK.
    public function mak(): BelongsTo
    {
        return $this->belongsTo(
            Mak::class,
            'Id_MAK',
            'Id_MAK'
        );
    }

    // Satu alokasi dapat menghasilkan beberapa paket pengadaan.
    public function pengadaan(): HasMany
    {
        return $this->hasMany(
            Pengadaan::class,
            'Id_alokasi',
            'Id_alokasi'
        );
    }
}
