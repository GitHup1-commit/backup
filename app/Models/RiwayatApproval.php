<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat persetujuan untuk seluruh tahap alur:
 *   Wadir 2 / PPK (persetujuan awal), Perencanaan, Memo Wadir 2 / Memo PPK,
 *   Review PP / Review PPK (dokumen pengadaan), Pembayaran Wadir 2 / Pembayaran PPK.
 */
class RiwayatApproval extends Model
{
    protected $table = 'riwayat_approval';
    protected $primaryKey = 'Id_approval';
    public $timestamps = false;

    protected $fillable = [
        'Id_pengadaan',
        'Id_pengajuan',
        'Id_user_approver',
        'Id_user_uploader',
        'Tahapan_approval',
        'Tanggal_approval',
        'Catatan',
        'Status_approval',
        'Versi_pengajuan',
        'Versi_pengadaan',
    ];

    protected $casts = [
        'Tanggal_approval' => 'date',
        'Versi_pengajuan' => 'integer',
        'Versi_pengadaan' => 'integer',
    ];

    /** Relasi BelongsTo: pejabat yang memberi keputusan (satu User). */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'Id_user_approver', 'Id_user');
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
