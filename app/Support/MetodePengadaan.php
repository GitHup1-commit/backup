<?php

namespace App\Support;

/**
 * Penentuan otomatis metode pengadaan dari nilai paket dan jenis pengadaan,
 * mengikuti batas Pengadaan Langsung pada Perpres 16/2018 jo. Perpres 46/2025 (Pasal 1 angka 40, 40a, 41):
 *   Barang / Jasa Lainnya  : <= Rp200.000.000 -> Pengadaan Langsung, di atasnya Tender
 *   Pekerjaan Konstruksi   : <= Rp400.000.000 -> Pengadaan Langsung, di atasnya Tender
 *   Jasa Konsultansi       : <= Rp100.000.000 -> Pengadaan Langsung, di atasnya Seleksi
 */
class MetodePengadaan
{
    public const LANGSUNG = 'Pengadaan Langsung';

    /** jenis (huruf kecil) => [batas Pengadaan Langsung, metode di atas batas] */
    public const ATURAN = [
        'barang' => [200_000_000, 'Tender'],
        'jasa' => [200_000_000, 'Tender'],
        'jasa lainnya' => [200_000_000, 'Tender'],
        'konstruksi' => [400_000_000, 'Tender'],
        'pekerjaan konstruksi' => [400_000_000, 'Tender'],
        'jasa konsultansi' => [100_000_000, 'Seleksi'],
    ];

    /** Saran metode pengadaan dari nilai dan jenis pengadaan (batas pengadaan langsung per jenis). */
    public static function tentukan(float|int|null $nilai, ?string $jenis): string
    {
        [$batas, $atas] = self::ATURAN[strtolower(trim((string) $jenis))] ?? self::ATURAN['barang'];

        return (float) $nilai <= $batas ? self::LANGSUNG : $atas;
    }

    /**
     * Routing reviu paket berdasarkan nilai pengadaan (desain "Routing Pengadaan"):
     *   < Rp50.000.000                 -> Pengadaan Langsung (tanpa reviu, langsung ke tahap kontrak)
     *   Rp50.000.000 - Rp200.000.000    -> Direviu PP, lalu dikonfirmasi PPK (kedua batas termasuk)
     *   > Rp200.000.000                -> Direviu PPK
     */
    public const BATAS_LANGSUNG = 50_000_000;
    public const BATAS_PP = 200_000_000;

    /** Jalur reviu dari nilai paket: < Rp50 juta Langsung, Rp50-200 juta PP (lalu PPK), > Rp200 juta PPK. */
    public static function routing(float|int|null $nilai): string
    {
        $nilai = (float) $nilai;

        return match (true) {
            $nilai < self::BATAS_LANGSUNG => 'Langsung',
            $nilai <= self::BATAS_PP => 'PP',
            default => 'PPK',
        };
    }

    /** Teks jalur reviu untuk ditampilkan (mis. "Direviu PP → PPK"). */
    public static function labelRouting(string $routing): string
    {
        return ['Langsung' => 'Pengadaan Langsung', 'PP' => 'Direviu PP → PPK', 'PPK' => 'Direviu PPK'][$routing] ?? $routing;
    }

    /** Keterangan aturan metode otomatis untuk jenis pengadaan tertentu. */
    public static function keterangan(?string $jenis): string
    {
        [$batas, $atas] = self::ATURAN[strtolower(trim((string) $jenis))] ?? self::ATURAN['barang'];

        return 'Otomatis: nilai s.d. ' . Format::rupiah($batas) . ' = ' . self::LANGSUNG . ', di atasnya = ' . $atas . ' (Perpres 46/2025).';
    }
}
