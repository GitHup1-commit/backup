@extends('layouts.'.($layoutRole ?? 'ppk'))

@section('judul_halaman', 'Detail Penyusunan Paket')
@section('menu_aktif', $menuAktif)
@section('url_kembali', $urlKembali)

@section('konten')

{{--
    Tahap 5 (PPBJ) Alur Perjalanan Pengadaan - hanya-baca.
    Kiri  : parameter paket yang disusun PPBJ (MAK, jenis, nilai, metode, jalur reviu, penanggung jawab, vendor) + dokumen pengadaan.
    Kanan : seluruh paket dalam permohonan yang sama beserta status, paket yang sedang dilacak ditandai.
    Variabel dari TampilTahapTracking: $paket, $dokumen, $paket_lain (lihat App\Support\Ppk\DataTahap::ppbj)
--}}
<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">

    <div class="space-y-6">
        <!-- Kartu parameter paket -->
        <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-5">
            <h2 class="border-b border-gray-200 pb-[14px] text-[17px] font-bold leading-6">Penyusunan Paket oleh PPBJ</h2>
            <dl class="mt-4 grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2">
                @foreach ($paket['baris'] as [$label, $isi])
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</dt>
                        <dd class="mt-1 text-[14px] leading-5 text-gray-900">{{ $isi }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($paket['catatan'])
                <p class="mb-[6px] mt-5 text-[12px] font-semibold text-gray-700">Catatan PPBJ</p>
                <div class="rounded-lg border border-gray-200 bg-[#f3f5f7] px-3 py-2.5 text-[13px] leading-[19px] text-gray-600">{{ $paket['catatan'] }}</div>
            @endif
        </section>

        <!-- Dokumen pengadaan yang diunggah PPBJ -->
        <x-pp.lampiran-pbj :lampiran="$dokumen" />
    </div>

    <!-- Kartu daftar paket dalam permohonan -->
    <section class="h-fit rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-5">
        <h2 class="border-b border-gray-200 pb-[14px] text-[17px] font-bold leading-6">Paket dalam Permohonan Ini</h2>
        <ul class="mt-4 space-y-2.5">
            @forelse ($paket_lain as $x)
                <li class="flex items-center gap-3 rounded-lg border px-3 py-2.5 {{ $x['ini'] ? 'border-tosca-400 bg-[#eef8f7]' : 'border-gray-200' }}">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[13px] font-bold leading-5">{{ $x['kode'] }}@if ($x['ini']) <span class="ml-1 text-[11px] font-semibold text-tosca-800">(dilacak)</span>@endif</p>
                        <p class="text-[11.5px] leading-4 text-gray-500">{{ $x['jenis'] }} · {{ $x['nilai'] }}</p>
                    </div>
                    <span class="shrink-0 whitespace-nowrap rounded-md px-2 py-1 text-[10.5px] font-bold {{ $x['pil'][1] }}">{{ $x['pil'][0] }}</span>
                </li>
            @empty
                <li class="text-[13px] text-gray-500">PPBJ belum membentuk paket.</li>
            @endforelse
        </ul>
    </section>
</div>

@endsection
