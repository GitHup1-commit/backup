<?php

namespace App\Support\Pp;

use App\Models\DokumenFile;
use App\Models\Pengadaan;
use App\Models\RiwayatApproval;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Data modul review dokumen pengadaan untuk PP (Pejabat Pengadaan) dan PPK (FR-18).
 *
 * Status tampilan:
 *   diproses : giliran Anda mereviu (PP: Review PP, PPK: Review PPK) - tombol aksi tampil
 *   tinjauan : paket sedang di tahap review pihak lain / masih disusun PPBJ
 *   ditolak  : dikembalikan PPK untuk perbaikan (Revisi)
 *   selesai  : review selesai (paket berlanjut ke kontrak dan seterusnya)
 */
class DataPengadaan
{
    /** Paket yang ditugaskan kepada pengguna login sebagai PP / PPK (Super Admin melihat semua) */
    public static function semua(string $peran = 'pp'): Collection
    {
        $user = Auth::user();
        $admin = $user?->namaRole() === 'Super Admin';

        return Pengadaan::with(['pengajuan', 'penugasanPP', 'penugasanPPK'])
            ->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)
            ->when(! $admin && $peran === 'pp', fn ($q) => $q->whereHas('penugasanPP', fn ($w) => $w->where('Id_user_pp', $user->Id_user)))
            ->when(! $admin && $peran === 'ppk', fn ($q) => $q->whereHas('penugasanPPK', fn ($w) => $w->where('Id_user_ppk', $user->Id_user)))
            ->orderByDesc('Id_pengadaan')
            ->get()
            ->map(fn (Pengadaan $p) => [
                'id' => $p->Id_pengadaan,
                'no_surat' => $p->pengajuan?->No_surat ?? '-',
                'tanggal_surat' => Format::tanggal($p->pengajuan?->Tanggal_surat),
                'jenis' => strtolower((string) $p->Jenis_pengadaan),
                'judul' => $p->pengajuan?->Judul_surat ?? '-',
                'nilai' => Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
                'status' => self::status($p, $peran),
                'posisi' => \App\Support\Alur::posisiPaket($p),
                'bulan' => Format::carbon($p->pengajuan?->Tanggal_surat)?->format('Y-m'),
                'unit' => $p->pengajuan?->Asal_surat,
            ]);
    }

    /** Status ringkas paket dari sudut pandang PP atau PPK (diproses bila giliran mereka, tinjauan bila menunggu pihak lain). */
    public static function status(Pengadaan $p, string $peran): string
    {
        return match ($p->Status_pengadaan) {
            Alur::P_REVIEW_PP => $peran === 'pp' ? 'diproses' : 'tinjauan',
            Alur::P_REVIEW_PPK => $peran === 'ppk' ? 'diproses' : 'tinjauan',
            Alur::P_REVISI => 'ditolak',
            Alur::P_DRAFT => 'tinjauan',
            default => 'selesai',
        };
    }

    /** Satu pengadaan lengkap untuk halaman Detail Pengadaan; null jika tidak ditemukan/tidak ditugaskan */
    public static function cari(int $id, string $peran = 'pp'): ?array
    {
        $p = Pengadaan::with(['pengajuan.dokumen', 'mak', 'dokumen', 'penugasanPP.petugas', 'penugasanPPK.petugas'])->find($id);

        if (! $p) {
            return null;
        }

        $user = Auth::user();
        if ($user && $user->namaRole() !== 'Super Admin') {
            $ditugaskan = match ($peran) {
                'pp' => $p->penugasanPP?->Id_user_pp === $user->Id_user,
                'ppk' => $p->penugasanPPK?->Id_user_ppk === $user->Id_user,
                default => true,
            };

            if (! $ditugaskan) {
                return null;
            }
        }

        $catatanPp = self::catatanTerakhir($p, 'Review PP');
        $catatanPpk = RiwayatApproval::where('Id_pengadaan', $p->Id_pengadaan)
            ->where('Tahapan_approval', 'Review PPK')
            ->whereNotNull('Catatan')
            ->orderByDesc('Id_approval')
            ->first();

        $lampiran = $p->dokumen
            ->whereIn('Kategori_dokumen', array_merge(['Dokumen Resmi'], \App\Models\Referensi::semuaNilai('Jenis Dokumen Kontrak')))
            ->concat($p->pengajuan?->dokumen?->whereIn('Kategori_dokumen', ['RAB', 'KAK', 'Spesifikasi']) ?? collect())
            ->map(fn (DokumenFile $d) => Format::berkas($d))
            ->values()
            ->all();

        $status = self::status($p, $peran);

        return [
            'id' => $p->Id_pengadaan,
            'status' => $status,
            'posisi' => \App\Support\Alur::posisiPaket($p),
            'routing' => \App\Support\MetodePengadaan::routing($p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
            'bisa_aksi' => $status === 'diproses',
            'vendor' => $p->Vendor ?: '-',
            'nilai_hps' => Format::rupiah($p->Nominal_harga_perkiraan ?? $p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
            'jenis' => trim(($p->Jenis_pengadaan ?: '-') . ' · ' . ($p->Metode_pengadaan ?: '-')),
            'kode_mak' => $p->mak ? $p->mak->Kode_MAK . ' - ' . $p->mak->Nama_MAK : '-',
            'catatan' => $catatanPp?->Catatan ?? ($p->Catatan_pengadaan ?: 'Belum ada catatan review.'),
            'catatan_revisi' => $catatanPpk?->Catatan ?? 'Belum ada catatan revisi.',
            'versi_catatan' => ((int) ($p->Versi_pengadaan ?: 1)) . '.0',
            'lampiran' => $lampiran,
            'ppk' => Format::identitas($p->penugasanPPK?->petugas, 'Belum ditugaskan'),
            'pp' => Format::identitas($p->penugasanPP?->petugas, 'Tanpa PP'),
            'tanggal_review' => Format::tanggal(now(), 'd F Y'),
            'nama_reviewer' => $user?->Nama_lengkap ?? '-',
            'judul_review' => $p->pengajuan?->Judul_surat ?? '-',
            'nomor_surat' => $p->pengajuan?->No_surat ?? '-',
        ];
    }

    /** Catatan reviu terbaru pada tahapan tertentu (Review PP / Review PPK). */
    private static function catatanTerakhir(Pengadaan $p, string $tahapan): ?RiwayatApproval
    {
        return RiwayatApproval::where('Id_pengadaan', $p->Id_pengadaan)
            ->where('Tahapan_approval', $tahapan)
            ->whereNotNull('Catatan')
            ->orderByDesc('Id_approval')
            ->first();
    }
}
