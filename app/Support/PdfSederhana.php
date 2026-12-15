<?php

namespace App\Support;

/**
 * Pembuat PDF teks sederhana (satu halaman A4, huruf Helvetica) tanpa pustaka tambahan.
 * Dipakai untuk dokumen yang diterbitkan sistem, mis. Perintah Pembayaran PPBJ.
 */
class PdfSederhana
{
    /** @param  array<int, string>  $baris  baris teks; baris diawali "# " dicetak sebagai judul */
    public static function buat(array $baris): string
    {
        $isi = "BT\n";
        $y = 800;

        foreach ($baris as $teks) {
            $judul = str_starts_with($teks, '# ');
            $teks = $judul ? substr($teks, 2) : $teks;
            $ukuran = $judul ? 15 : 11;
            $aman = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::latin($teks));
            $isi .= sprintf("/F1 %d Tf\n1 0 0 1 56 %d Tm\n(%s) Tj\n", $ukuran, $y, $aman);
            $y -= $judul ? 26 : 18;
        }

        $isi .= "ET\n";

        $objek = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length ' . strlen($isi) . " >>\nstream\n" . $isi . 'endstream',
        ];

        $pdf = "%PDF-1.4\n";
        $offset = [];

        foreach ($objek as $i => $o) {
            $offset[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objek) + 1) . "\n0000000000 65535 f \n";

        foreach ($offset as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf . "trailer\n<< /Size " . (count($objek) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    /** Ubah teks UTF-8 ke Windows-1252 agar dapat ditulis di PDF sederhana; karakter yang tidak didukung diganti "?". */
    private static function latin(string $teks): string
    {
        $hasil = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $teks);

        return $hasil === false ? preg_replace('/[^\x20-\x7E]/', '?', $teks) : $hasil;
    }
}
