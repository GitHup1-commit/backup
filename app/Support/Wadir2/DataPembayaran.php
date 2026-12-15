<?php

namespace App\Support\Wadir2;

use App\Models\Pengadaan;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;

/**
 * Data halaman "Pembayaran" Wadir 2 dan PPK: paket pembayaran yang dikirim PPBJ untuk disetujui secara paralel (FR-25).
 * Id = Id_pengadaan. Kunci status: diproses (perlu keputusan Anda), tinjauan (menunggu pihak lain), selesai.
 */
class DataPembayaran
{
    public const STATUS_TAMPIL = [Alur::P_PERSETUJUAN_BAYAR, Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN, Alur::P_SELESAI];

    /** Nama tahapan persetujuan bayar sesuai role: Pembayaran PPK atau Pembayaran Wadir 2. */
    public static function tahapan(string $prefixRute): string
    {
        return $prefixRute === 'ppk' ? 'Pembayaran PPK' : 'Pembayaran Wadir 2';
    }

    /** Semua paket pembayaran yang relevan untuk role */
    public static function semua(string $prefixRute = 'wadir2'): Collection
    {
        $tahapan = self::tahapan($prefixRute);

        return Pengadaan::with(['pengajuan', 'pembayaran'])
            ->where(function ($q) {
                $q->whereIn('Status_pengadaan', self::STATUS_TAMPIL)
                    ->orWhereHas('pembayaran');
            })
            ->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)
            ->orderByDesc('Id_pengadaan')
            ->get()
            ->map(fn (Pengadaan $p) => [
                'id' => $p->Id_pengadaan,
                'no_surat' => $p->pengajuan?->No_surat ?? '-',
                'tanggal_surat' => Format::tanggal($p->pengajuan?->Tanggal_surat),
                'jenis' => strtolower((string) $p->Jenis_pengadaan) ?: '-',
                'judul' => $p->pengajuan?->Judul_surat ?? '-',
                'nilai' => Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
                'status' => self::statusUntuk($p, $tahapan),
                'bulan' => Format::carbon($p->pengajuan?->Tanggal_surat)?->format('Y-m'),
                'unit' => $p->pengajuan?->Asal_surat,
            ]);
    }

    /** Status ringkas persetujuan bayar bagi role tertentu (perlu keputusan, menunggu pihak lain, atau selesai). */
    public static function statusUntuk(Pengadaan $p, string $tahapan): string
    {
        if ($p->Status_pengadaan !== Alur::P_PERSETUJUAN_BAYAR) {
            return in_array($p->Status_pengadaan, [Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN, Alur::P_SELESAI], true) ? 'selesai' : 'tinjauan';
        }

        return Alur::approvalPengadaan($p, $tahapan, Alur::terminAktif($p)) ? 'tinjauan' : 'diproses';
    }

    /** Satu paket pembayaran untuk halaman "Persetujuan Paket Pembayaran"; null jika tidak ditemukan */
    public static function cari(int $id, string $prefixRute = 'wadir2'): ?array
    {
        $p = Pengadaan::with(['pengajuan', 'penugasanPPK.petugas', 'pembayaran.dokumen', 'dokumen'])->find($id);

        if (! $p || ! ($p->pembayaran->isNotEmpty() || in_array($p->Status_pengadaan, self::STATUS_TAMPIL, true))) {
            return null;
        }

        $termin = Alur::terminAktif($p);
        $bayar = $p->pembayaran->firstWhere('Termin_ke', $termin) ?? $p->pembayaran->sortByDesc('Termin_ke')->first();
        $tahapan = self::tahapan($prefixRute);

        $wadir = Alur::approvalPengadaan($p, 'Pembayaran Wadir 2', $termin);
        $ppk = Alur::approvalPengadaan($p, 'Pembayaran PPK', $termin);
        $milikSaya = $tahapan === 'Pembayaran PPK' ? $ppk : $wadir;

        // Dokumen pembayaran termin aktif + dokumen kontrak/SPK sebagai dasar pembayaran
        $dokumen = ($bayar?->dokumen ?? collect())
            ->whereNotIn('Kategori_dokumen', ['Bukti Transfer', 'Perintah Pembayaran'])
            ->concat($p->dokumen->whereIn('Kategori_dokumen', \App\Models\Referensi::semuaNilai('Jenis Dokumen Kontrak')))
            ->sortByDesc('Id_dokumen')
            ->map(fn ($d) => Format::berkas($d))
            ->values()
            ->all();

        $nilai = $bayar?->Nominal_dibayar ?? $p->Nominal_harga_akhir ?? $p->Nominal_anggaran;
        $jumlahTermin = (int) ($p->Jumlah_termin ?: 1);

        return [
            'id' => $p->Id_pengadaan,
            'judul' => $p->pengajuan?->Judul_surat ?? '-',
            'kode' => $p->kode() . ' · ' . ($p->pengajuan?->No_surat ?? '-'),
            'unit' => $p->pengajuan?->Asal_surat ?? '-',
            'nilai' => Format::rupiah($nilai, false),
            'vendor' => $p->Vendor ?: '-',
            'ppk' => $p->penugasanPPK?->petugas?->Nama_lengkap ?? '-',
            'catatan' => 'Paket pembayaran termin ' . $termin . ' dari ' . $jumlahTermin . ' diteruskan ke Keuangan hanya setelah PPK DAN Wadir 2 menyetujui.',
            'informasi' => [
                ['ID Paket', self::idPaket($p, $termin)],
                ['Kontrak', $p->Nomor_kontrak ?: '-'],
                ['Termin', $termin . ' dari ' . $jumlahTermin],
                ['Dikirim PPBJ', $bayar?->Tanggal_kirim_dokumen ? Format::waktu($bayar->Tanggal_kirim_dokumen, 'd M Y H:i') : '-'],
                ['Persetujuan PPK', $ppk ? $ppk->Status_approval . ' · ' . Format::tanggal($ppk->Tanggal_approval) : 'Menunggu'],
                ['Catatan PPK', $ppk?->Catatan ?: '-'],
                ['Persetujuan Wadir 2', $wadir ? $wadir->Status_approval . ' · ' . Format::tanggal($wadir->Tanggal_approval) : 'Menunggu'],
                ['Status Anda', $milikSaya ? $milikSaya->Status_approval : ($p->Status_pengadaan === Alur::P_PERSETUJUAN_BAYAR ? 'Menunggu keputusan' : '-')],
            ],
            'wadir2' => Alur::kartu('Wadir 2', 'Wakil Direktur 2', $wadir, 'Wadir 2'),
            'kartu_ppk' => Alur::kartu('PPK', 'Pejabat Pembuat Komitmen', $ppk, $p->penugasanPPK?->petugas?->Nama_lengkap ?? 'PPK'),
            'perencanaan' => Alur::kartu('PPK', 'Pejabat Pembuat Komitmen', $ppk, 'PPK'),
            'bisa_memutuskan' => $p->Status_pengadaan === Alur::P_PERSETUJUAN_BAYAR && $milikSaya === null,
            'dokumen' => $dokumen,
        ];
    }

    /** Nomor paket pembayaran berpola PAY/PBJ/tahun/id-termin. */
    public static function idPaket(Pengadaan $p, int $termin): string
    {
        return sprintf('PAY/PBJ/%s/%04d-%d', now()->format('Y'), $p->Id_pengadaan, $termin);
    }
}
