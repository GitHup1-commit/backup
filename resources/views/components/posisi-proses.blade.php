{{--
    Indikator posisi proses paket saat ini, mis. "Review di PP", "Review di PPK", "Persetujuan Wadir 2".
    Props: posisi (string), routing (Langsung|PP|PPK, opsional)
--}}
@props(['posisi' => null, 'routing' => null])

@if ($posisi)
    @php
        $jalur = ['Langsung' => 'Pengadaan Langsung (tanpa reviu)', 'PP' => 'Direviu PP → PPK (Rp50–200 juta)', 'PPK' => 'Direviu PPK (> Rp200 juta)'][$routing] ?? null;
    @endphp
    <div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-[#cdeee9] bg-[#f3fbfa] px-4 py-3']) }} role="status">
        <span class="text-[12px] font-semibold uppercase tracking-wide text-gray-500">Posisi proses saat ini</span>
        <span class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-[13px] font-bold text-tosca-900 shadow-[0_1px_2px_rgba(15,23,42,0.06)]">
            <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-tosca-600 opacity-60"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-tosca-600"></span></span>
            {{ $posisi }}
        </span>
        @if ($jalur)
            <span class="text-[12px] text-gray-600">Jalur reviu: <span class="font-semibold text-gray-800">{{ $jalur }}</span></span>
        @endif
    </div>
@endif
