<?php

namespace App\Support;

use App\Models\DokumenFile;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;

/** Helper format tampilan yang dipakai bersama seluruh role. */
class Format
{
    /** "Rp 1.250.000" dari angka/teks; '-' bila kosong */
    public static function rupiah(mixed $nilai, bool $spasi = true): string
    {
        if ($nilai === null || $nilai === '') {
            return '-';
        }

        $angka = is_numeric($nilai) ? (float) $nilai : (float) preg_replace('/[^\d]/', '', (string) $nilai);

        return 'Rp' . ($spasi ? ' ' : '') . number_format($angka, 0, ',', '.');
    }

    /** Angka murni dari input berformat rupiah ("Rp 1.250.000,00" -> 1250000) */
    public static function angka(mixed $nilai): int
    {
        if ($nilai === null || $nilai === '') {
            return 0;
        }

        if (is_numeric($nilai)) {
            return (int) round((float) $nilai);
        }

        $teks = (string) $nilai;
        // Buang bagian desimal ",00" format Indonesia.
        $teks = preg_replace('/,\d{1,2}$/', '', trim($teks));

        return (int) preg_replace('/\D+/', '', $teks);
    }

    /** Tanggal format Indonesia, contoh "14 Feb 2026" */
    public static function tanggal(mixed $tanggal, string $pola = 'd M Y'): string
    {
        $c = self::carbon($tanggal);

        return $c ? $c->locale('id')->translatedFormat($pola) : '-';
    }

    /** Tanggal + jam, contoh "14 Februari 2026 09:30 WIB" */
    public static function waktu(mixed $tanggal, string $pola = 'd F Y H:i'): string
    {
        $c = self::carbon($tanggal);

        return $c ? $c->locale('id')->translatedFormat($pola) . ' WIB' : '-';
    }

    /** Ubah nilai tanggal (string/DateTime) menjadi objek Carbon; kosong menjadi null. */
    public static function carbon(mixed $tanggal): ?CarbonInterface
    {
        if ($tanggal === null || $tanggal === '') {
            return null;
        }

        if ($tanggal instanceof CarbonInterface) {
            return $tanggal;
        }

        try {
            return Carbon::parse($tanggal);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Inisial dua huruf */
    public static function inisial(?string $nama): string
    {
        return collect(preg_split('/\s+/', trim((string) $nama)))
            ->filter()
            ->take(2)
            ->map(fn ($kata) => mb_strtoupper(mb_substr($kata, 0, 1)))
            ->implode('') ?: '-';
    }

    /** Identitas ringkas pengguna untuk kartu identitas */
    public static function identitas(?User $user, string $bawaan = '-'): array
    {
        return [
            'nama' => $user?->Nama_lengkap ?? $bawaan,
            'nip' => $user?->NIP ?: '-',
            'inisial' => self::inisial($user?->Nama_lengkap ?? $bawaan),
        ];
    }

    /** Ukuran berkas di disk public ("1,2 MB"); '-' bila berkas tidak ada */
    public static function ukuran(?string $path): string
    {
        if (! $path) {
            return '-';
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return '-';
        }

        $bytes = $disk->size($path);

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', '.') . ' KB';
        }

        return $bytes . ' B';
    }

    /** Nama berkas tanpa awalan acak hasil unggah */
    public static function namaBerkas(?string $path): string
    {
        return $path ? basename($path) : '-';
    }

    /** "Nama.pdf · PDF · 1,2 MB · 14 Okt 2026" untuk komponen berkas */
    public static function keteranganBerkas(DokumenFile $dokumen): string
    {
        $ekstensi = strtoupper(pathinfo($dokumen->File_path, PATHINFO_EXTENSION)) ?: '-';

        return implode(' · ', [
            self::namaBerkas($dokumen->File_path),
            $ekstensi,
            self::ukuran($dokumen->File_path),
            self::tanggal($dokumen->Tanggal_dokumen),
        ]);
    }

    /** Bentuk umum satu berkas untuk berbagai komponen tampilan */
    public static function berkas(DokumenFile $dokumen): array
    {
        return [
            'id' => $dokumen->Id_dokumen,
            'nama' => self::namaBerkas($dokumen->File_path),
            'ukuran' => self::ukuran($dokumen->File_path),
            'kategori' => $dokumen->Kategori_dokumen,
            'judul' => $dokumen->Kategori_dokumen,
            'berkas' => self::namaBerkas($dokumen->File_path),
            'tipe' => strtoupper(pathinfo($dokumen->File_path, PATHINFO_EXTENSION)) ?: '-',
            'tanggal' => self::tanggal($dokumen->Tanggal_dokumen),
            'keterangan' => self::keteranganBerkas($dokumen),
            'url' => route('berkas.unduh', $dokumen->Id_dokumen),
            'url_lihat' => route('berkas.lihat', $dokumen->Id_dokumen),
        ];
    }
}
