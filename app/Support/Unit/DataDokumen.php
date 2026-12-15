<?php

namespace App\Support\Unit;

use App\Models\DokumenFile;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Data halaman Dokumen (User Unit): seluruh berkas yang terkait pengajuan milik pengguna login,
 * baik lampiran permohonan maupun dokumen pengadaan, kontrak/SPK, dan pembayaran turunannya.
 *
 * Kunci jenis  : kontrak, spk, pembayaran, permohonan
 * Kunci status : aktif, selesai, diproses, menunggu
 */
class DataDokumen
{
    public const LABEL_JENIS = [
        'kontrak'    => 'Kontrak',
        'spk'        => 'SPK',
        'pembayaran' => 'Pembayaran',
        'permohonan' => 'Permohonan',
    ];

    public const LABEL_STATUS = [
        'aktif'    => 'Aktif',
        'selesai'  => 'Selesai',
        'diproses' => 'Diproses',
        'menunggu' => 'Menunggu',
    ];

    /** Kategori dokumen -> jenis tampilan */
    private const JENIS_KATEGORI = [
        'Surat Kontrak' => 'kontrak', 'Kontrak' => 'kontrak', 'Dokumen Resmi' => 'kontrak', 'Dokumen Vendor' => 'kontrak',
        'SPK' => 'spk', 'Surat Pesanan' => 'spk',
        'Invoice' => 'pembayaran', 'Dokumen Pembayaran' => 'pembayaran', 'Perintah Pembayaran' => 'pembayaran',
        'Bukti Transfer' => 'pembayaran', 'Dokumen Legal Vendor' => 'pembayaran',
    ];

    /** Seluruh dokumen milik pengguna */
    public static function semua(): Collection
    {
        static $cache = null;

        return $cache ??= DokumenFile::with(['pengajuan', 'pengadaan.pengajuan'])
            ->where(function ($q) {
                $q->whereHas('pengajuan', fn ($p) => $p->where('Id_user_pemohon', Auth::id()))
                    ->orWhereHas('pengadaan.pengajuan', fn ($p) => $p->where('Id_user_pemohon', Auth::id()));
            })
            ->whereNotIn('Kategori_dokumen', ['Foto Barang'])
            ->orderByDesc('Tanggal_dokumen')
            ->orderByDesc('Id_dokumen')
            ->get()
            ->map(function (DokumenFile $d) {
                $jenis = self::JENIS_KATEGORI[$d->Kategori_dokumen] ?? 'permohonan';
                $pengajuan = $d->pengajuan ?? $d->pengadaan?->pengajuan;
                $status = self::status($d, $pengajuan?->Status_surat);
                $tanggal = Format::carbon($d->Tanggal_dokumen) ?? now();

                return [
                    'id' => $d->Id_dokumen,
                    'jenis' => $jenis,
                    'status' => $status,
                    'judul' => $d->Kategori_dokumen . ' - ' . ($pengajuan?->Judul_surat ?? Format::namaBerkas($d->File_path)),
                    'ukuran' => Format::ukuran($d->File_path),
                    'tipe' => strtoupper(pathinfo($d->File_path, PATHINFO_EXTENSION)) ?: 'PDF',
                    'ikon' => in_array($jenis, ['spk', 'kontrak'], true) ? 'gear' : 'dokumen',
                    'tanggal' => $tanggal,
                    'url' => route('berkas.unduh', $d->Id_dokumen),
                    'label_jenis' => self::LABEL_JENIS[$jenis],
                    'label_status' => self::LABEL_STATUS[$status],
                    'tgl' => $tanggal->copy()->locale('id')->translatedFormat('d M Y'),
                    'bulan' => $tanggal->format('Y-m'),
                ];
            });
    }

    /** Daftar bulan unik (terbaru dahulu) untuk pilihan filter Tanggal: ['2026-10' => 'Oktober 2026', ...] */
    public static function pilihanBulan(): array
    {
        return self::semua()
            ->sortByDesc('bulan')
            ->mapWithKeys(fn ($d) => [$d['bulan'] => $d['tanggal']->copy()->locale('id')->translatedFormat('F Y')])
            ->all();
    }

    /** Status dokumen untuk tampilan User Unit (terverifikasi, menunggu, atau perlu perbaikan) berdasarkan status permohonan dan paket. */
    private static function status(DokumenFile $d, ?string $statusSurat): string
    {
        $statusPaket = $d->pengadaan?->Status_pengadaan;

        if ($statusSurat === Alur::SELESAI || $statusPaket === Alur::P_SELESAI) {
            return 'selesai';
        }

        if (in_array($statusPaket, [Alur::P_PENGIRIMAN, Alur::P_DITERIMA, Alur::P_PERSETUJUAN_BAYAR, Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN], true)) {
            return 'aktif';
        }

        if (in_array($statusSurat, [Alur::DRAFT, Alur::MENUNGGU, Alur::REVISI, Alur::DITOLAK], true)) {
            return 'menunggu';
        }

        return 'diproses';
    }
}
