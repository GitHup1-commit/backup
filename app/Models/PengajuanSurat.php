<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PengajuanSurat extends Model
{
    protected $table = 'pengajuan_surat';

    protected $primaryKey = 'Id_pengajuan';

    public $timestamps = false;

    protected $fillable = [
        'Id_user_pemohon',
        'Tujuan_pengadaan',
        'Status_surat',
        'Asal_surat',
        'Tanggal_surat',
        'Judul_surat',
        'No_surat',
        'Nominal_pengadaan',
        'Versi_pengajuan',
    ];

    protected $casts = [
        'Tanggal_surat' => 'date',
        'Versi_pengajuan' => 'integer',
    ];

    /** Relasi BelongsTo: pengguna yang mengajukan (satu User). */
    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user_pemohon',
            'Id_user'
        );
    }

    /** Relasi HasMany: dokumen/lampiran (banyak DokumenFile). */
    public function dokumen(): HasMany
    {
        return $this->hasMany(
            DokumenFile::class,
            'Id_pengajuan',
            'Id_pengajuan'
        );
    }

/** Relasi HasMany: paket pengadaan (banyak Pengadaan). */
public function pengadaan(): HasMany
{
    return $this->hasMany(
        Pengadaan::class,
        'Id_pengajuan',
        'Id_pengajuan'
    );
}
// Relasi ke seluruh alokasi MAK dari pengajuan.
public function alokasiMak(): HasMany
{
    return $this->hasMany(
        AlokasiMak::class,
        'Id_pengajuan',
        'Id_pengajuan'
    );
}

// Relasi ke riwayat persetujuan.
public function riwayatApproval(): HasMany
{
    return $this->hasMany(
        RiwayatApproval::class,
        'Id_pengajuan',
        'Id_pengajuan'
    );
}

// Nominal pengajuan dalam bentuk angka (kolom disimpan sebagai teks).
public function nominalAngka(): int
{
    return (int) preg_replace('/\D+/', '', (string) $this->Nominal_pengadaan);
}
}
