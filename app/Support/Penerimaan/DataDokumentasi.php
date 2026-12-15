<?php

namespace App\Support\Penerimaan;

use App\Models\Pengadaan;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Data modul Penerimaan (Perlengkapan) dari database. Id = Id_pengadaan.
 * Status: "dijalankan" (kontrak terbit, barang belum dicatat) dan "selesai" (penerimaan sudah dicatat, hanya baca).
 */
class DataDokumentasi
{
    /** Seluruh paket yang sedang dikirim atau sudah diterima (bahan tabel Dashboard Perlengkapan). */
    public static function semua(): Collection
    {
        return Pengadaan::with(['pengajuan', 'penerimaan'])
            ->where(function ($q) {
                $q->where('Status_pengadaan', Alur::P_PENGIRIMAN)->orWhereHas('penerimaan');
            })
            ->orderByDesc('Id_pengadaan')
            ->get()
            ->map(fn (Pengadaan $p) => [
                'id' => $p->Id_pengadaan,
                'no_surat' => $p->pengajuan?->No_surat ?? '-',
                'tanggal_surat' => Format::tanggal($p->pengajuan?->Tanggal_surat),
                'nomor_spk' => $p->Nomor_kontrak ?: '-',
                'judul' => $p->pengajuan?->Judul_surat ?? '-',
                'status' => $p->penerimaan ? 'selesai' : 'dijalankan',
                'tgl_kirim' => Format::tanggal($p->Target_pengiriman),
                'bulan' => Format::carbon($p->pengajuan?->Tanggal_surat)?->format('Y-m'),
                'unit' => $p->pengajuan?->Asal_surat,
            ]);
    }

    /** Satu penerimaan lengkap untuk halaman Dokumentasi Penerimaan; null jika paket belum sampai tahap pengiriman */
    public static function cari(int $id): ?array
    {
        $p = Pengadaan::with(['pengajuan', 'penerimaan.petugas', 'dokumen'])->find($id);

        if (! $p || (! $p->penerimaan && $p->Status_pengadaan !== Alur::P_PENGIRIMAN)) {
            return null;
        }

        $terima = $p->penerimaan;
        $selesai = (bool) $terima;
        $nomor = $terima?->Nomor_penerimaan ?? sprintf('PB-%s-%04d', now()->format('Y'), $p->Id_pengadaan);

        $foto = $p->dokumen->where('Kategori_dokumen', 'Foto Barang')->values()
            ->map(fn ($d, $i) => [
                'id' => $d->Id_dokumen,
                'label' => 'Foto ' . ($i + 1),
                'url' => route('berkas.lihat', $d->Id_dokumen),
            ])->all();

        $lampiran = $p->dokumen
            ->whereIn('Kategori_dokumen', ['Dokumen Pendukung', 'Dokumen Serah Terima', 'Sertifikat Uji Fungsi', 'BAST', 'Surat Jalan'])
            ->map(fn ($d) => ['judul' => $d->Kategori_dokumen, 'berkas' => Format::namaBerkas($d->File_path), 'url' => route('berkas.unduh', $d->Id_dokumen)])
            ->values()->all();

        $tepatWaktu = $terima && $p->Target_pengiriman
            ? ($terima->Tanggal_terima->lte($p->Target_pengiriman) ? 'Sesuai Jadwal' : 'Terlambat')
            : 'Target';

        return [
            'id' => $p->Id_pengadaan,
            'status' => $selesai ? 'selesai' : 'dijalankan',
            'nomor_spk' => $p->Nomor_kontrak ?: '-',
            'nomor' => $nomor,
            'banner' => $selesai
                ? "Penerimaan barang berhasil dicatat. No Penerimaan: {$nomor} · Dicatat " . Format::tanggal($terima->Dicatat_pada ?? $terima->Tanggal_terima, 'd F Y, H:i') . ' WIB'
                : '',
            'informasi' => [
                ['Nomor Surat Permohonan', $p->pengajuan?->No_surat ?? '-'],
                ['Nomor SPK / Kontrak', $p->Nomor_kontrak ?: '-'],
                ['Vendor / Penyedia', $p->Vendor ?: '-'],
                ['Jenis Pengadaan', ($p->Jenis_pengadaan ?: '-') . ': ' . ($p->pengajuan?->Judul_surat ?? '-')],
                ['Tanggal SPK', Format::tanggal($p->Tanggal_terbit_kontrak, 'd F Y')],
                ['Metode Pelaksanaan', $p->Metode_pengadaan ?: '-'],
                ['Tanggal Pengiriman', Format::tanggal($p->Target_pengiriman, 'd F Y') . " ({$tepatWaktu})"],
            ],
            'status_verifikasi' => $selesai ? 'Telah Diterima' : 'Menunggu Penerimaan',
            'penerima' => $selesai ? [
                'nama' => $terima->Nama_penerima ?? $terima->petugas?->Nama_lengkap ?? '-',
                'unit' => $terima->Unit_penerima ?? '-',
                'tanggal' => Format::tanggal($terima->Tanggal_terima, 'd F Y'),
                'catatan' => $terima->Catatan_terima ?: '-',
            ] : null,
            'tanda_tangan' => $terima?->Tanda_tangan && Storage::disk('public')->exists($terima->Tanda_tangan)
                ? route('berkas.tanda-tangan', $terima->Id_penerimaan)
                : null,
            'foto' => $foto,
            'lampiran' => $lampiran,
        ];
    }
}
