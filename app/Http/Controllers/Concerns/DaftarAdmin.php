<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Menyusun variabel halaman daftar Super Admin (kartu, kepala tabel, baris, pencarian, filter, paginasi) dari satu "bagian"
 * data (lihat App\Support\Admin\DataAdmin). Dipakai bersama oleh Dashboard dan semua halaman master/transaksi/sistem,
 * sehingga seluruhnya dirender oleh satu view generik: resources/views/admin/daftar.blade.php.
 */
trait DaftarAdmin
{
    /** Jumlah baris per halaman */
    private int $perHalamanAdmin = 6;

    /**
     * @param  array  $bagian  satu elemen DataAdmin (judul, deskripsi, kartu, kolom, baris, tambah, ...)
     */
    protected function susunDaftar(Request $request, array $bagian): array
    {
        $kolom = $bagian['kolom'];

        // Kolom yang menjadi dasar filter: ditentukan bagian, selain itu kolom "pil" pertama, selain itu kolom pertama
        $kunciFilter = $bagian['filter']
            ?? collect($kolom)->firstWhere('tipe', 'pil')['kunci'] ?? $kolom[0]['kunci'];
        $labelFilter = collect($kolom)->firstWhere('kunci', $kunciFilter)['label'];

        $semua = collect($bagian['baris']);
        $opsiFilter = $semua->pluck($kunciFilter)->unique()->values()->all();
        // Kartu bernilai 0 yang labelnya nama status tetap bisa diklik (hasilnya tabel kosong, sesuai angka kartu)
        $opsiKartu = collect($bagian['kartu'] ?? [])->filter(fn ($k) => (int) $k['jumlah'] === 0 && ! str_starts_with(strtolower((string) $k['label']), 'total'))
            ->pluck('label')->map(fn ($l) => (string) $l)->all();
        $opsiSaring = array_values(array_unique(array_merge(array_map('strval', $opsiFilter), $opsiKartu)));

        $q = trim((string) $request->query('q', ''));
        $dipilih = \App\Support\FilterStatus::dipilih($request, $opsiSaring);
        $status = implode(',', $dipilih);

        // Pencarian mencocokkan semua kolom teks pada baris
        $hasil = $semua
            ->when($q !== '', fn ($c) => $c->filter(fn (array $b) => stripos(implode(' ', array_map('strval', $b)), $q) !== false))
            ->when($dipilih !== [], fn ($c) => $c->filter(fn (array $b) => in_array((string) ($b[$kunciFilter] ?? ''), $dipilih, true)))
            ->values();

        $total = $hasil->count();
        $totalHalaman = max(1, (int) ceil($total / $this->perHalamanAdmin));
        $halaman = min(max(1, (int) $request->query('page', 1)), $totalHalaman);
        $baris = $hasil->forPage($halaman, $this->perHalamanAdmin)->values();

        return [
            'pageTitle'       => $bagian['judul'],
            'pageDescription' => $bagian['deskripsi'],
            'summaryCards'    => $this->susunKartu($bagian['kartu'], $opsiSaring, $semua, $kunciFilter),
            'tableHeaders'    => $kolom,
            'rows'            => $baris,
            'totalData'       => $total,
            'paginasi'        => [
                'halaman'       => $halaman,
                'total_halaman' => $totalHalaman,
                'dari'          => $total === 0 ? 0 : ($halaman - 1) * $this->perHalamanAdmin + 1,
                'sampai'        => ($halaman - 1) * $this->perHalamanAdmin + $baris->count(),
                'total'         => $total,
            ],
            'filter'          => ['q' => $q, 'status' => $status],
            'filterOpsi'      => $opsiFilter,
            'filterLabel'     => $labelFilter,
            'tampilTambah'    => $bagian['tambah'],
            'menuAktif'       => $bagian['menu'],
            // Isian modal Detail; bila tidak didefinisikan, diambil dari kolom tabel
            'detail'          => isset($bagian['objek']) ? [
                'objek'  => $bagian['objek'],
                'judul'  => $bagian['judul'],
                'fields' => $bagian['detail'] ?? array_map(fn (array $k) => ['label' => $k['label'], 'kunci' => $k['kunci']], $kolom),
            ] : null,
        ];
    }

    /**
     * Kartu ringkasan Admin yang selalu sesuai isi tabel:
     * - kartu "Total ..." menampilkan semua baris,
     * - kartu lain dipertahankan hanya bila labelnya cocok dengan nilai pada kolom filter, dan angkanya dihitung ulang dari baris tabel,
     * - minimal 2 dan maksimal 5 kartu (dilengkapi dari nilai filter yang paling sering muncul bila kurang).
     */
    protected function susunKartu(array $kartu, array $opsiFilter, \Illuminate\Support\Collection $semua, string $kunciFilter): array
    {
        $hitung = fn (string $nilai) => $semua->filter(fn ($b) => (string) ($b[$kunciFilter] ?? '') === $nilai)->count();
        $hasil = [];

        // Kartu yang angka & filternya diatur sendiri oleh controller (mis. Dashboard Admin)
        if ($kartu !== [] && collect($kartu)->every(fn ($k) => ! empty($k['tetap']))) {
            return array_slice($kartu, 0, 5);
        }

        foreach ($this->kartuBisaDiklik($kartu, $opsiFilter) as $k) {
            if (array_key_exists('url', $k)) {
                $hasil[] = $k;
            } elseif (($k['status'] ?? null) === '') {
                $hasil[] = ['jumlah' => $semua->count()] + $k;
            } elseif (isset($k['status'])) {
                $hasil[] = ['jumlah' => $hitung($k['status'])] + $k;
            }
        }

        $hasil = collect($hasil)->unique(fn ($k) => $k['status'] ?? $k['url'])->values();
        if (! $hasil->contains(fn ($k) => ($k['status'] ?? null) === '')) {
            $hasil->prepend(['jumlah' => $semua->count(), 'status' => '', 'label' => 'Total Data']);
        }

        // Lengkapi sampai minimal 2 kartu dengan nilai filter yang paling sering muncul
        if ($hasil->count() < 2) {
            $semua->pluck($kunciFilter)->map(fn ($v) => (string) $v)->filter(fn ($v) => $v !== '' && $v !== '-')
                ->countBy()->sortDesc()->keys()
                ->reject(fn ($v) => $hasil->contains(fn ($k) => ($k['status'] ?? null) === $v))
                ->take(4)
                ->each(fn ($v) => $hasil->push(['jumlah' => $hitung($v), 'status' => $v, 'label' => $v]));
        }

        return $hasil->take(5)->all();
    }

    /**
     * Kartu ringkasan dapat diklik untuk menyaring tabel: kartu "Total ..." menampilkan semua data,
     * kartu yang labelnya memuat nilai status pada kolom filter menyaring ke status tersebut.
     * Kartu boleh menentukan 'status' atau 'url' sendiri.
     */
    protected function kartuBisaDiklik(array $kartu, array $opsiFilter): array
    {
        return array_map(function (array $k) use ($opsiFilter) {
            if (array_key_exists('status', $k) || array_key_exists('url', $k)) {
                return $k;
            }
            if (str_starts_with(strtolower((string) $k['label']), 'total')) {
                return $k + ['status' => ''];
            }
            $cocok = collect($opsiFilter)
                ->map(fn ($o) => (string) $o)
                ->filter(fn ($o) => $o !== '' && $o !== '-' && stripos((string) $k['label'], $o) !== false)
                ->sortByDesc(fn ($o) => strlen($o))
                ->first();

            return $cocok !== null ? $k + ['status' => $cocok] : $k;
        }, $kartu);
    }
}
