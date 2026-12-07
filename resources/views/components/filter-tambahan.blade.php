{{--
    Isian filter tambahan (FR-30): Bulan dan Unit. Dipasang di dalam panel Filter (elemen details) sebelum tombol "Terapkan".
    Props:
      opsi   : ['bulan' => ['2026-10' => 'Oktober 2026', ...], 'unit' => ['Fakultas Teknik', ...]] (null = tidak ditampilkan)
      filter : nilai filter aktif (kunci bulan, unit)
--}}
@props(['opsi' => null, 'filter' => []])

@if ($opsi)
    <label for="filter-bulan" class="mb-1.5 mt-3 block text-[12px] font-semibold text-gray-600">Bulan</label>
    <select id="filter-bulan" name="bulan" class="h-9 w-full rounded-md border border-gray-200 bg-white px-2 text-[13px] outline-none focus:border-tosca-600">
        <option value="">Semua</option>
        @foreach ($opsi['bulan'] ?? [] as $kunci => $label)
            <option value="{{ $kunci }}" @selected(($filter['bulan'] ?? '') === $kunci)>{{ $label }}</option>
        @endforeach
    </select>

    @if (! empty($opsi['unit']))
        <label for="filter-unit" class="mb-1.5 mt-3 block text-[12px] font-semibold text-gray-600">Unit</label>
        <select id="filter-unit" name="unit" class="h-9 w-full rounded-md border border-gray-200 bg-white px-2 text-[13px] outline-none focus:border-tosca-600">
            <option value="">Semua</option>
            @foreach ($opsi['unit'] as $namaUnit)
                <option value="{{ $namaUnit }}" @selected(($filter['unit'] ?? '') === $namaUnit)>{{ $namaUnit }}</option>
            @endforeach
        </select>
    @endif
@endif
