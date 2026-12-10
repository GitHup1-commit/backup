{{--
    Kartu statistik standar SIMPATIK-PBJ (desain Figma "User - Dashboard"):
    angka besar di kiri, label di kanan, hiasan gelombang tosca di pojok kanan bawah.

    Kartu dapat diklik untuk menyaring tabel di bawahnya:
      status : nilai filter (?status=...), boleh beberapa dipisah koma; '' = tampilkan semua (reset filter)
      url    : tujuan lain (mis. menu lain) bila data kartu ada di halaman berbeda
    Klik ulang kartu yang sedang aktif akan menghapus filter.
--}}
@props(['jumlah' => 0, 'label' => '', 'status' => null, 'url' => null])

@php
    $statusAktif = (string) request()->query('status', '');
    $aktif = $status !== null && $status !== '' && $statusAktif === $status;
    $tautan = $url ?? ($status === null ? null : request()->fullUrlWithQuery([
        'status' => ($aktif || $status === '') ? null : $status,
        'page' => null,
    ]));
    $kelas = 'relative grid h-[104px] grid-cols-[132px_1fr] overflow-hidden rounded-2xl border bg-white shadow-[0_1px_3px_rgba(15,23,42,0.06)] '
        . ($aktif ? 'border-tosca-600 ring-2 ring-tosca-600/40' : 'border-gray-100')
        . ($tautan ? ' cursor-pointer transition hover:-translate-y-0.5 hover:shadow-[0_6px_16px_rgba(15,76,92,0.12)]' : '');
@endphp

@if ($tautan)
    <a href="{{ $tautan }}" {{ $attributes->merge(['class' => $kelas]) }} @if ($aktif) aria-current="true" @endif title="{{ $aktif ? 'Klik untuk menampilkan semua data' : 'Klik untuk menyaring tabel' }}">
@else
    <div {{ $attributes->merge(['class' => $kelas]) }}>
@endif
    <p class="flex items-center pl-[28px] text-[56px] font-bold leading-none text-[#11182a]">{{ $jumlah }}</p>
    <p class="mt-[20px] whitespace-pre-line pr-3 text-[18px] font-semibold leading-[22px] text-[#50627f]">{{ $label }}</p>
    <svg class="pointer-events-none absolute bottom-0 right-0 h-[48px] w-[118px]" viewBox="0 0 118 48" fill="none" aria-hidden="true">
        <path d="M0 48 C40 46 72 38 118 0 L118 48 Z" fill="{{ $aktif ? '#1b998b' : '#57818d' }}"/>
    </svg>
@if ($tautan)
    </a>
@else
    </div>
@endif
