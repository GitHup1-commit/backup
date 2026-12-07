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
    public static function simpan(UploadedFile $berkas, string $folder, string $disk = 'public'): string
    {
        $nama = self::namaAman($berkas->getClientOriginalName(), $berkas->extension());

        return $berkas->storeAs(trim($folder, '/').'/'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)), $nama, $disk);
    }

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
