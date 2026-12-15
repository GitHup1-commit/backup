<?php

namespace App\Support;

use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\RiwayatApproval;

/**
 * Label pil status yang mengikuti TAHAP PROSES dan SUDUT PANDANG ROLE.
 *
 * Contoh: permohonan yang paketnya sedang direviu PP tampil "REVIU PP" bagi User Unit,
 * tetapi "PERLU REVIU" bagi PP (karena PP yang harus bertindak).
 * Kunci filter kartu (status di tabel) tidak berubah; yang berubah hanya teks & warna pil.
 *
 * Role: unit, wadir2, ppk, perencanaan, ppbj, pp, perlengkapan, keuangan, admin
 */
class LabelStatus
{
    public const WARNA = [
        'abu' => 'bg-[#f1f2f6] text-gray-500',
        'oranye' => 'bg-[#fff1e0] text-[#d87705]',
        'kuning' => 'bg-[#fef3c7] text-[#c98a00]',
        'ungu' => 'bg-[#f4e8fc] text-[#9b30e0]',
        'merah' => 'bg-[#fef2f2] text-[#e5322d]',
        'hijau' => 'bg-[#d9f5e5] text-[#1fa35c]',
        'biru' => 'bg-[#e0efff] text-[#2563eb]',
        'nila' => 'bg-[#e8eafd] text-[#4f46e5]',
        'tosca' => 'bg-[#d3f4ec] text-[#14a085]',
    ];

    /** Bentuk pasangan [label, kelas warna] untuk lencana status. */
    private static function pil(string $label, string $warna): array
    {
        return [$label, self::WARNA[$warna]];
    }

    /** Pil status untuk satu permohonan (daftar pengajuan) */
    public static function pengajuan(PengajuanSurat $p, string $role): array
    {
        return match ($p->Status_surat) {
            Alur::DRAFT => self::pil('DRAF', 'abu'),
            Alur::MENUNGGU => self::persetujuanAwal($p, $role),
            Alur::REVISI => $role === 'unit' ? self::pil('PERLU REVISI', 'ungu') : self::pil('REVISI DI UNIT', 'ungu'),
            Alur::DITOLAK => self::pil('DITOLAK', 'merah'),
            Alur::DISETUJUI_AWAL => $role === 'perencanaan' ? self::pil('PERLU MAK', 'oranye') : self::pil('PENETAPAN MAK', 'biru'),
            Alur::MENUNGGU_MEMO => self::memoMak($p, $role),
            Alur::DIPROSES_PPBJ => self::tahapPengadaan($p),
            Alur::SELESAI => self::pil('SELESAI', 'hijau'),
            Alur::DIBATALKAN => self::pil('DIBATALKAN', 'merah'),
            default => self::pil(strtoupper((string) $p->Status_surat), 'abu'),
        };
    }

    /** Pil status untuk satu paket pengadaan */
    public static function paket(Pengadaan $p, string $role): array
    {
        return match ($p->Status_pengadaan) {
            Alur::P_DRAFT => $role === 'ppbj' ? self::pil('DRAF', 'abu') : self::pil('DISUSUN PPBJ', 'abu'),
            Alur::P_REVISI => $role === 'ppbj' ? self::pil('PERLU REVISI', 'ungu') : self::pil('REVISI DI PPBJ', 'ungu'),
            Alur::P_REVIEW_PP => $role === 'pp' ? self::pil('PERLU REVIU', 'oranye') : self::pil('REVIU PP', 'kuning'),
            Alur::P_REVIEW_PPK => $role === 'ppk' ? self::pil('PERLU REVIU', 'oranye') : self::pil('REVIU PPK', 'kuning'),
            Alur::P_KONTRAK => $role === 'ppbj' ? self::pil('PERLU KONTRAK', 'oranye') : self::pil('KONTRAK / SPK', 'nila'),
            Alur::P_PENGIRIMAN => $role === 'perlengkapan' ? self::pil('MENUNGGU BARANG', 'oranye') : self::pil('PENGIRIMAN', 'biru'),
            Alur::P_DITERIMA => $role === 'ppbj' ? self::pil('PERLU DOK. BAYAR', 'oranye') : self::pil('BARANG DITERIMA', 'tosca'),
            Alur::P_PERSETUJUAN_BAYAR => self::persetujuanBayar($p, $role),
            Alur::P_SIAP_PERINTAH => $role === 'ppbj' ? self::pil('PERLU PERINTAH', 'oranye') : self::pil('PERINTAH BAYAR', 'nila'),
            Alur::P_PEMBAYARAN => $role === 'keuangan' ? self::pil('PERLU DIBAYAR', 'oranye') : self::pil('PEMBAYARAN', 'tosca'),
            Alur::P_SELESAI => self::pil('SELESAI', 'hijau'),
            Alur::P_DIBATALKAN => self::pil('DIBATALKAN', 'merah'),
            default => self::pil(strtoupper((string) $p->Status_pengadaan), 'abu'),
        };
    }

    /**
     * Pil untuk satu baris tabel berdasarkan id-nya; role diambil dari akun yang sedang login.
     * jenis: pengajuan | paket | pembayaran
     */
    public static function baris(string $jenis, mixed $id, ?string $role = null): array
    {
        static $cache = [];
        $role ??= self::roleSaya();
        $kunci = "{$jenis}:{$id}:{$role}";

        return $cache[$kunci] ??= match ($jenis) {
            'pengajuan' => ($m = PengajuanSurat::with('pengadaan')->find($id)) ? self::pengajuan($m, $role) : self::pil('-', 'abu'),
            'paket' => ($m = Pengadaan::find($id)) ? self::paket($m, $role) : self::pil('-', 'abu'),
            'pembayaran' => ($m = \App\Models\Pembayaran::with('pengadaan')->find($id)) && $m->pengadaan
                ? self::paket($m->pengadaan, $role) : self::pil('-', 'abu'),
            default => self::pil('-', 'abu'),
        };
    }

    /** Role akun yang login dalam bentuk kunci singkat */
    public static function roleSaya(): string
    {
        return match (auth()->user()?->role?->Nama_role) {
            'User Unit' => 'unit',
            'Wadir 2' => 'wadir2',
            'PPK' => 'ppk',
            'Perencanaan' => 'perencanaan',
            'PPBJ' => 'ppbj',
            'PP' => 'pp',
            'Perlengkapan' => 'perlengkapan',
            'Keuangan' => 'keuangan',
            default => 'admin',
        };
    }

    /** Teks posisi singkat (untuk panel login & tracking ringkas) */
    public static function posisiPengajuan(PengajuanSurat $p): string
    {
        return ucwords(strtolower(self::pengajuan($p, 'unit')[0]));
    }

    // ------------------------------------------------------------------

    /** Label persetujuan awal: Wadir 2/PPK melihat PERLU TINJAUAN atau TUNGGU pihak lain; role lain melihat PERSETUJUAN AWAL. */
    private static function persetujuanAwal(PengajuanSurat $p, string $role): array
    {
        if (! in_array($role, ['wadir2', 'ppk'], true)) {
            return self::pil('PERSETUJUAN AWAL', 'oranye');
        }
        $sudah = RiwayatApproval::where('Id_pengajuan', $p->Id_pengajuan)
            ->where('Versi_pengajuan', $p->Versi_pengajuan)
            ->whereIn('Tahapan_approval', ['Wadir 2', 'PPK'])
            ->where('Status_approval', 'Disetujui')
            ->pluck('Tahapan_approval')->all();
        $saya = $role === 'wadir2' ? 'Wadir 2' : 'PPK';

        return in_array($saya, $sudah, true)
            ? self::pil('TUNGGU ' . ($saya === 'PPK' ? 'WADIR 2' : 'PPK'), 'biru')
            : self::pil('PERLU TINJAUAN', 'oranye');
    }

    /** Label tahap memo MAK: Wadir 2/PPK melihat PERLU MEMO atau TUNGGU pihak lain; role lain melihat MEMO MAK. */
    private static function memoMak(PengajuanSurat $p, string $role): array
    {
        if (! in_array($role, ['wadir2', 'ppk'], true)) {
            return self::pil('MEMO MAK', 'biru');
        }
        $sudah = RiwayatApproval::where('Id_pengajuan', $p->Id_pengajuan)
            ->whereNull('Id_pengadaan')
            ->whereIn('Tahapan_approval', ['Memo Wadir 2', 'Memo PPK'])
            ->pluck('Tahapan_approval')->all();
        $saya = $role === 'wadir2' ? 'Memo Wadir 2' : 'Memo PPK';

        return in_array($saya, $sudah, true)
            ? self::pil('TUNGGU ' . ($role === 'wadir2' ? 'PPK' : 'WADIR 2'), 'biru')
            : self::pil('PERLU MEMO', 'oranye');
    }

    /** Permohonan di PPBJ: tampilkan tahap paket yang paling tertinggal */
    private static function tahapPengadaan(PengajuanSurat $p): array
    {
        $paket = Alur::paketUtama($p);
        if ($paket === null) {
            return self::pil('PEMAKETAN PPBJ', 'nila');
        }

        return match (Alur::tahapPaket($paket)) {
            5 => self::pil('PENGADAAN PPBJ', 'nila'),
            6 => self::pil($paket->Status_pengadaan === Alur::P_REVIEW_PP ? 'REVIU PP' : 'REVIU PPK', 'kuning'),
            7 => self::pil('KONTRAK / SPK', 'nila'),
            8 => self::pil('PENGIRIMAN', 'biru'),
            9, 10 => self::pil('PEMBAYARAN', 'tosca'),
            11 => self::pil('SELESAI', 'hijau'),
            default => self::pil('DIPROSES PPBJ', 'nila'),
        };
    }

    /** Label persetujuan bayar: Wadir 2/PPK melihat PERLU MEMO BAYAR atau TUNGGU pihak lain; role lain melihat MEMO BAYAR. */
    private static function persetujuanBayar(Pengadaan $p, string $role): array
    {
        if (! in_array($role, ['wadir2', 'ppk'], true)) {
            return self::pil('MEMO BAYAR', 'kuning');
        }
        $termin = Alur::terminAktif($p);
        $sudah = RiwayatApproval::where('Id_pengadaan', $p->Id_pengadaan)
            ->whereIn('Tahapan_approval', ['Pembayaran Wadir 2', 'Pembayaran PPK'])
            ->where('Versi_pengajuan', $termin)
            ->where('Versi_pengadaan', (int) $p->Versi_pengadaan)
            ->where('Status_approval', 'Disetujui')
            ->pluck('Tahapan_approval')->all();
        $saya = $role === 'wadir2' ? 'Pembayaran Wadir 2' : 'Pembayaran PPK';

        return in_array($saya, $sudah, true)
            ? self::pil('TUNGGU ' . ($role === 'wadir2' ? 'PPK' : 'WADIR 2'), 'biru')
            : self::pil('PERLU MEMO BAYAR', 'oranye');
    }
}
