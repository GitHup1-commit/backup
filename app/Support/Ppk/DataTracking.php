<?php

namespace App\Support\Ppk;

use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;

/**
 * Data menu Tracking (PPK & Super Admin): seluruh pengajuan (kecuali draf milik orang lain) beserta 10 tahap alurnya.
 * Kunci status tabel: draft, revisi, ditolak, diproses, pembayaran, selesai.
 */
class DataTracking
{
    /** Seluruh permohonan non-draf untuk tabel Tracking (nomor surat, judul, tahap, status). */
    public static function daftar(): Collection
    {
        return PengajuanSurat::with('pengadaan')
            ->where('Status_surat', '<>', Alur::DRAFT)
            ->orderByDesc('Id_pengajuan')
            ->get()
            ->map(fn (PengajuanSurat $p) => [
                'id' => $p->Id_pengajuan,
                'no_surat' => $p->No_surat,
                'tgl_surat' => Format::tanggal($p->Tanggal_surat),
                'judul' => $p->Judul_surat,
                'status' => self::status($p),
                'tahap' => $tahap = Alur::tahapAktif($p),
                // Tag untuk kartu ringkasan tracking (per kelompok tahap)
                'kelompok' => [match (true) {
                    $tahap <= 5 => 'tahap-permohonan',
                    $tahap <= 7 => 'tahap-pengadaan',
                    $tahap === 8 => 'tahap-dokumentasi',
                    default => 'tahap-pembayaran',
                }],
                'tgl_kirim' => Format::tanggal($p->Tanggal_surat),
                'bulan' => Format::carbon($p->Tanggal_surat)?->format('Y-m'),
                'unit' => $p->Asal_surat,
            ]);
    }

    /** Status ringkas permohonan untuk tabel Tracking; tahap 9-10 ditandai "pembayaran". */
    public static function status(PengajuanSurat $p): string
    {
        $ringkas = Alur::statusRingkas($p->Status_surat);

        if ($ringkas === 'diproses' && in_array(Alur::tahapAktif($p), [9, 10], true)) {
            return 'pembayaran';
        }

        return $ringkas;
    }

    /** Data Detail Tracking satu permohonan: informasi pengadaan, pilihan paket, dan 10 tahap alur (mengikuti paket terpilih). */
    public static function cari(int $id, mixed $idPaket = null): ?array
    {
        $p = PengajuanSurat::with(['pengadaan', 'pemohon'])->find($id);

        if (! $p) {
            return null;
        }

        return [
            'id' => $p->Id_pengajuan,
            'status' => self::status($p),
            'nomor_surat' => $p->No_surat,
            'unit_pengaju' => $p->Asal_surat ?? '-',
            'judul' => $p->Judul_surat,
            'tujuan' => $p->Tujuan_pengadaan,
            'total_anggaran' => Format::rupiah($p->Nominal_pengadaan) . ',00',
            // Tracking per paket pengadaan (?paket=): tahap 5-10 mengikuti paket terpilih
            'paket_dipilih' => ($paket = Alur::paketDipilih($p, $idPaket))?->Id_pengadaan,
            'paket_label' => $paket ? $paket->kode() . ' · ' . $paket->Jenis_pengadaan . ' — ' . Alur::posisiPaket($paket) : null,
            'pilihan_paket' => Alur::pilihanPaket($p),
            'alur' => Alur::alur($p, $paket),
            'model' => $p,
        ];
    }
}
