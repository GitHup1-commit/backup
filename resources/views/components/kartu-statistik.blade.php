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
    $kelas = 'relative grid h-[104px] grid-cols-[132px_1fr] overflow-hidden rounded-2xl rounded-br-none border bg-white shadow-[0_1px_3px_rgba(15,23,42,0.06)] '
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
    {{-- Pojok kanan bawah tajam (90°) dengan gelombang tosca, sesuai desain Figma --}}
    <svg class="pointer-events-none absolute bottom-0 right-0 h-[49px] w-[94px]" viewBox="0 0 94 49" fill="none" aria-hidden="true">
        <defs>
            <linearGradient id="gelombang-kartu-{{ $aktif ? 'aktif' : 'biasa' }}" x1="0" y1="49" x2="94" y2="0" gradientUnits="userSpaceOnUse">
                <stop offset="0" stop-color="{{ $aktif ? '#2fb3a3' : '#6c9aa3' }}"/>
                <stop offset="1" stop-color="{{ $aktif ? '#15897c' : '#2e6a75' }}"/>
            </linearGradient>
        </defs>
        <path d="M0 49 C26 48 44 42 58 31 C71 21 82 9 94 0 L94 49 Z" fill="url(#gelombang-kartu-{{ $aktif ? 'aktif' : 'biasa' }})"/>
    </svg>
@if ($tautan)
    </a>
@else
    </div>
@endif
