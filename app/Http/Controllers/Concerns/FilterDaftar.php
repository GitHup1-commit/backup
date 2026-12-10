<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pencarian, filter (status, bulan, unit), dan paginasi GET untuk tabel daftar (FR-30).
 * Setiap baris boleh memiliki kunci: no_surat, judul, status, bulan (Y-m), unit.
 */
trait FilterDaftar
{
    protected int $barisPerHalaman = 6;

    /** @return array{baris: Collection, total: int, paginasi: array, filter: array, opsi: array} */
    protected function saringDaftar(Request $request, Collection $semua, array $statusBoleh): array
    {
        $q = trim((string) $request->query('q', ''));
        // Status boleh lebih dari satu (dipisah koma), mis. dari kartu ringkasan "menunggu,diproses".
        // Selain status baris, nilai juga dicocokkan ke tag 'kelompok' baris (mis. tahap-pembayaran).
        $dipilih = \App\Support\FilterStatus::dipilih($request, $statusBoleh);
        $status = implode(',', $dipilih);

        $opsiBulan = $semua->pluck('bulan')->filter()->unique()->sortDesc()
            ->mapWithKeys(fn ($b) => [$b => Carbon::createFromFormat('Y-m', $b)->locale('id')->translatedFormat('F Y')])
            ->all();
        $opsiUnit = $semua->pluck('unit')->filter(fn ($u) => $u && $u !== '-')->unique()->sort()->values()->all();

        $bulan = (string) $request->query('bulan', '');
        $bulan = array_key_exists($bulan, $opsiBulan) ? $bulan : '';
        $unit = (string) $request->query('unit', '');
        $unit = in_array($unit, $opsiUnit, true) ? $unit : '';

        $hasil = $semua
            ->when($q !== '', fn ($c) => $c->filter(fn (array $p) => stripos((string) ($p['no_surat'] ?? ''), $q) !== false
                || stripos((string) ($p['judul'] ?? ''), $q) !== false))
            ->when($dipilih !== [], fn ($c) => $c->filter(fn (array $p) => in_array($p['status'] ?? null, $dipilih, true)
                || array_intersect((array) ($p['kelompok'] ?? []), $dipilih) !== []))
            ->when($bulan !== '', fn ($c) => $c->where('bulan', $bulan))
            ->when($unit !== '', fn ($c) => $c->where('unit', $unit))
            ->values();

        $per = $this->barisPerHalaman;
        $total = $hasil->count();
        $totalHalaman = max(1, (int) ceil($total / $per));
        $halaman = min(max(1, (int) $request->query('page', 1)), $totalHalaman);
        $baris = $hasil->forPage($halaman, $per)->values();

        return [
            'baris' => $baris,
            'total' => $total,
            'paginasi' => [
                'halaman' => $halaman,
                'total_halaman' => $totalHalaman,
                'dari' => $total === 0 ? 0 : ($halaman - 1) * $per + 1,
                'sampai' => ($halaman - 1) * $per + $baris->count(),
                'total' => $total,
            ],
            'filter' => ['q' => $q, 'status' => $status, 'bulan' => $bulan, 'unit' => $unit],
            'opsi' => ['bulan' => $opsiBulan, 'unit' => $opsiUnit],
        ];
    }

}
