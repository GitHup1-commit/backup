<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pengadaan extends Model
{
    protected $table = 'pengadaan';

    protected $primaryKey = 'Id_pengadaan';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = false;

    protected $fillable = [
    'Id_pengajuan',
    'Id_MAK',
    'Id_alokasi',
    'Jenis_pengadaan',
    'Metode_pengadaan',
    'Nominal_anggaran',
    'Status_pengadaan',
    'Jumlah_termin',
    'Vendor',
    'Tanggal_mulai',
    'Nomor_pengadaan',
    'Target_pengiriman',
    'Tanggal_pengingat',
    'Nominal_harga_perkiraan',
    'Nominal_harga_akhir',
    'Catatan_pengadaan',
    'Id_PPK_assigned',
    'Id_user_ppbj',
    'Nomor_kontrak',
    'Jenis_dokumen_kontrak',
    'Tanggal_terbit_kontrak',
    'Status_kontrak',
    'Versi_pengadaan',
    'Dibuat_pada',
    'Diperbarui_pada',
];

    protected $casts = [
        'Nominal_anggaran' => 'decimal:2',
        'Nominal_harga_perkiraan' => 'decimal:2',
        'Nominal_harga_akhir' => 'decimal:2',
        'Jumlah_termin' => 'integer',
        'Tanggal_mulai' => 'date',
        'Target_pengiriman' => 'date',
        'Tanggal_pengingat' => 'date',
        'Tanggal_terbit_kontrak' => 'date',
        'Versi_pengadaan' => 'integer',
        'Dibuat_pada' => 'datetime',
        'Diperbarui_pada' => 'datetime',
    ];

    // Relasi ke pengajuan surat.
    
    /** Relasi BelongsTo: permohonan asal (satu PengajuanSurat). */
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

    // Relasi ke alokasi MAK.
    public function alokasiMak(): BelongsTo
    {
        return $this->belongsTo(
            AlokasiMak::class,
            'Id_alokasi',
            'Id_alokasi'
        );
    }

    // Relasi ke penugasan PP.
    public function penugasanPP(): HasOne
    {
        return $this->hasOne(
            PenugasanPP::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Relasi ke penugasan PPK.
    public function penugasanPPK(): HasOne
    {
        return $this->hasOne(
            PenugasanPPK::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Relasi ke seluruh pembayaran.
    public function pembayaran(): HasMany
    {
        return $this->hasMany(
            Pembayaran::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Relasi ke rencana termin pengadaan.
    public function terminPengadaan(): HasMany
    {
        return $this->hasMany(
            TerminPengadaan::class,
            'Id_pengadaan',
            'Id_pengadaan'
        )->orderBy('Termin_ke');
    }

    // Relasi ke seluruh dokumen pengadaan.
    public function dokumen(): HasMany
    {
        return $this->hasMany(
            DokumenFile::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Relasi ke penerimaan barang (satu pengadaan, satu catatan penerimaan).
    public function penerimaan(): HasOne
    {
        return $this->hasOne(
            PenerimaanBarang::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Relasi ke riwayat persetujuan pengadaan (review PP/PPK, persetujuan pembayaran).
    public function riwayatApproval(): HasMany
    {
        return $this->hasMany(
            RiwayatApproval::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Relasi ke pengingat (reminder) jadwal pengiriman dan pembayaran.
    public function reminder(): HasMany
    {
        return $this->hasMany(
            Reminder::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    // Petugas PPBJ yang membentuk paket.
    public function petugasPpbj(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user_ppbj',
            'Id_user'
        );
    }

    // Kode paket untuk tampilan, contoh PBJ-2026-0007.
    public function kode(): string
    {
        $tahun = $this->pengajuan?->Tanggal_surat?->format('Y') ?? now()->format('Y');

        return sprintf('PBJ-%s-%04d', $tahun, $this->Id_pengadaan);
    }
}
