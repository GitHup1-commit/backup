<?php

namespace App\Support\Keuangan;

use App\Models\Pembayaran;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;

/**
 * Data modul Keuangan (FR-28, FR-29): perintah bayar dari PPBJ dan realisasinya. Id = Id_pembayaran.
 * Status: "diproses" (perintah terbit, menunggu realisasi) dan "selesai" (sudah dibayar/lunas).
 */
class DataPenerimaan
{
    /** Seluruh pembayaran yang sudah diperintahkan atau lunas (bahan tabel Dashboard Keuangan). */
    public static function semua(): Collection
    {
        return Pembayaran::with('pengadaan.pengajuan')
            ->whereIn('Status_bayar', ['Menunggu Pembayaran', 'Lunas'])
            ->orderByDesc('Id_pembayaran')
            ->get()
            ->map(fn (Pembayaran $b) => [
                'id' => $b->Id_pembayaran,
                'no_surat' => $b->pengadaan?->pengajuan?->No_surat ?? '-',
                'tanggal_surat' => Format::tanggal($b->pengadaan?->pengajuan?->Tanggal_surat),
                'nomor_spk' => ($b->pengadaan?->Nomor_kontrak ?: '-') . ' · Termin ' . $b->Termin_ke,
                'judul' => $b->pengadaan?->pengajuan?->Judul_surat ?? '-',
                'status' => $b->Status_bayar === 'Lunas' ? 'selesai' : 'diproses',
                'tgl_kirim' => Format::tanggal($b->Tanggal_perintah),
                'bulan' => Format::carbon($b->Tanggal_perintah ?? $b->pengadaan?->pengajuan?->Tanggal_surat)?->format('Y-m'),
                'unit' => $b->pengadaan?->pengajuan?->Asal_surat,
            ]);
    }

    /** Pembayaran terakhir (lunas atau sedang diproses) milik satu paket */
    public static function cariPaket(int $idPengadaan): ?array
    {
        $id = Pembayaran::where('Id_pengadaan', $idPengadaan)
            ->whereIn('Status_bayar', ['Menunggu Pembayaran', 'Lunas'])
            ->orderByDesc('Termin_ke')
            ->value('Id_pembayaran');

        return $id ? self::cari($id) : null;
    }

    /** Satu pembayaran lengkap; null jika tidak ditemukan atau perintah belum terbit */
    public static function cari(int $id): ?array
    {
        $b = Pembayaran::with(['pengadaan.pengajuan', 'pengadaan.penugasanPPK.petugas', 'pengadaan.dokumen', 'petugasKeuangan', 'petugasPpbj', 'dokumen'])
            ->whereIn('Status_bayar', ['Menunggu Pembayaran', 'Lunas'])
            ->find($id);

        if (! $b) {
            return null;
        }

        $p = $b->pengadaan;
        $nilai = Format::rupiah($b->Nominal_dibayar);
        $jumlahTermin = (int) ($p->Jumlah_termin ?: 1);
        $wadir = Alur::approvalPengadaan($p, 'Pembayaran Wadir 2', $b->Termin_ke, true);
        $ppk = Alur::approvalPengadaan($p, 'Pembayaran PPK', $b->Termin_ke, true);

        $dokumenPaket = $b->dokumen->whereNotIn('Kategori_dokumen', ['Bukti Transfer']);
        $bukti = $b->dokumen->firstWhere('Kategori_dokumen', 'Bukti Transfer');
        $perintah = $b->dokumen->firstWhere('Kategori_dokumen', 'Perintah Pembayaran');

        return [
            'id' => $b->Id_pembayaran,
            'status' => $b->Status_bayar === 'Lunas' ? 'selesai' : 'diproses',

            // ----- Keadaan "diproses" -----
            'nilai_pencairan' => $nilai,
            'informasi' => [
                ['label' => 'Nama Vendor / Rekanan', 'nilai' => $p->Vendor ?: '-'],
                ['label' => 'Termin', 'nilai' => $b->Termin_ke . ' dari ' . $jumlahTermin],
                ['label' => 'No. Kontrak Induk', 'nilai' => $p->Nomor_kontrak ?: '-'],
                ['label' => 'Nomor Perintah', 'nilai' => $b->Nomor_perintah ?: '-'],
            ],
            'ringkasan_realisasi' => [
                ($b->Nomor_perintah ?: '-') . ' | ' . ($p->Vendor ?: '-') . ' | ' . $nilai,
                'Nomor Surat: ' . ($p->pengajuan?->No_surat ?? '-'),
                $b->Status_bayar === 'Lunas' ? 'Proses Keuangan: selesai.' : 'Proses Keuangan: belum dikonfirmasi selesai.',
            ],
            'tanggal_pembayaran' => now()->format('Y-m-d'),
            'jumlah_dibayar' => $nilai,
            'nilai_bruto' => old('nilai_bruto', $nilai),
            'nilai_netto' => old('nilai_netto', ''),
            'dokumen_pendukung' => $dokumenPaket->map(fn ($d) => [
                'nama' => Format::namaBerkas($d->File_path),
                'keterangan' => $d->Kategori_dokumen . ' • ' . Format::ukuran($d->File_path),
                'url' => route('berkas.unduh', $d->Id_dokumen),
                'url_lihat' => route('berkas.lihat', $d->Id_dokumen),
            ])->values()->all(),
            'pernyataan_dana' => "Saya menyatakan bahwa dana transfer senilai {$nilai} telah didebit dari Kas Negara/Instansi.",

            // ----- Keadaan "selesai" -----
            'waktu_selesai' => Format::waktu($b->Selesai_pada ?? $b->Tanggal_bayar),
            'pengadaan' => [
                'judul' => $p->pengajuan?->Judul_surat ?? '-',
                'kode' => $p->kode() . ' · ' . ($p->pengajuan?->No_surat ?? '-'),
                'status' => $p->Status_pengadaan === Alur::P_SELESAI ? 'Selesai' : 'Termin ' . $b->Termin_ke . ' Lunas',
                'info' => [
                    ['label' => 'Unit', 'nilai' => $p->pengajuan?->Asal_surat ?? '-'],
                    ['label' => 'Nilai Pengadaan', 'nilai' => Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran, false)],
                    ['label' => 'Vendor', 'nilai' => $p->Vendor ?: '-'],
                    ['label' => 'PPK', 'nilai' => $p->penugasanPPK?->petugas?->Nama_lengkap ?? '-'],
                ],
            ],
            'bukti' => [
                'jumlah_dibayar' => Format::rupiah($b->Neto ?? $b->Nominal_dibayar, false),
                'rincian' => [
                    ['label' => 'Nilai Bruto', 'nilai' => Format::rupiah($b->Bruto ?? $b->Nominal_dibayar, false)],
                    ['label' => 'Nilai Netto', 'nilai' => Format::rupiah($b->Neto ?? $b->Nominal_dibayar, false)],
                    ['label' => 'Nomor Referensi', 'nilai' => $b->Nomor_referensi ?: '-'],
                    ['label' => 'Metode Pembayaran', 'nilai' => 'Transfer Bank'],
                    ['label' => 'Penerima', 'nilai' => $p->Vendor ?: '-'],
                    ['label' => 'Termin', 'nilai' => $b->Termin_ke . ' dari ' . $jumlahTermin],
                    ['label' => 'Tanggal & Waktu', 'nilai' => Format::waktu($b->Selesai_pada ?? $b->Tanggal_bayar)],
                    ['label' => 'Dicatat oleh', 'nilai' => ($b->petugasKeuangan?->Nama_lengkap ?? '-') . ' — Keuangan'],
                    ['label' => 'Catatan', 'nilai' => $b->Catatan_bayar ?: '-'],
                    ['label' => 'Status', 'nilai' => $b->Status_bayar],
                ],
                'berkas' => $bukti
                    ? ['judul' => 'Bukti Transfer Bank', 'keterangan' => Format::keteranganBerkas($bukti), 'url' => route('berkas.unduh', $bukti->Id_dokumen)]
                    : ['judul' => 'Bukti Transfer Bank', 'keterangan' => 'Belum diunggah', 'url' => '#'],
            ],
            'terkait' => [
                'rincian' => [
                    ['label' => 'Nomor Perintah', 'nilai' => $b->Nomor_perintah ?: '-'],
                    ['label' => 'Diterbitkan oleh', 'nilai' => ($b->petugasPpbj?->Nama_lengkap ?? '-') . ' — PPBJ'],
                    ['label' => 'Tanggal Perintah', 'nilai' => Format::waktu($b->Tanggal_perintah, 'd M Y H:i')],
                    ['label' => 'ID Paket', 'nilai' => \App\Support\Wadir2\DataPembayaran::idPaket($p, $b->Termin_ke)],
                    ['label' => 'Nomor Kontrak', 'nilai' => $p->Nomor_kontrak ?: '-'],
                    ['label' => 'PPK', 'nilai' => $ppk?->approver?->Nama_lengkap ?? '-'],
                    ['label' => 'Wadir 2', 'nilai' => $wadir?->approver?->Nama_lengkap ?? '-'],
                ],
                'berkas' => collect([$perintah])->filter()
                    ->concat($dokumenPaket->where('Kategori_dokumen', '<>', 'Perintah Pembayaran'))
                    ->map(fn ($d) => ['judul' => $d->Kategori_dokumen, 'keterangan' => Format::keteranganBerkas($d), 'url' => route('berkas.unduh', $d->Id_dokumen)])
                    ->values()->all(),
            ],
        ];
    }
}
