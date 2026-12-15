<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Menyimpan berkas unggahan dengan nama aslinya.
 * Tiap unggahan mendapat subfolder unik, sehingga nama file asli tetap utuh
 * (basename(File_path) = nama asli) tanpa bentrok dengan unggahan lain.
 */
class Unggah
{
    /** Simpan berkas unggahan ke folder dengan nama aman; mengembalikan path berkas. */
    public static function simpan(UploadedFile $berkas, string $folder, string $disk = 'public'): string
    {
        $nama = self::namaAman($berkas->getClientOriginalName(), $berkas->extension());

        return $berkas->storeAs(trim($folder, '/').'/'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)), $nama, $disk);
    }

    /**
     * Simpan semua file dari satu isian unggah (boleh satu file atau banyak: name="x[]").
     * @return string[] daftar path tersimpan (kosong bila tidak ada file)
     */
    public static function simpanSemua(\Illuminate\Http\Request $request, string $nama, string $folder, string $disk = 'public'): array
    {
        $berkas = $request->file($nama);
        $berkas = $berkas === null ? [] : (is_array($berkas) ? $berkas : [$berkas]);

        return array_values(array_map(fn (UploadedFile $b) => self::simpan($b, $folder, $disk), array_filter($berkas)));
    }

    /** Bersihkan nama berkas dari karakter berbahaya dan pastikan ekstensinya ada. */
    public static function namaAman(?string $nama, ?string $ekstensiCadangan = null): string
    {
        $nama = str_replace(['/', '\\', "\0"], '-', (string) $nama);
        $nama = preg_replace('/[\x00-\x1F\x7F]+/u', '', $nama);
        $nama = trim(preg_replace('/\s+/u', ' ', $nama), ' .');

        if ($nama === '') {
            $nama = 'berkas'.($ekstensiCadangan ? '.'.$ekstensiCadangan : '');
        }

        return Str::limit($nama, 150, '');
    }
}
