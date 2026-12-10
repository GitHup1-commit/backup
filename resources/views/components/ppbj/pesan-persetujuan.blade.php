{{--
    Pesan dari Wadir 2 dan PPK yang menyertai memo persetujuan pembayaran (ditampilkan di halaman PPBJ).
    Props: pesan = [['pihak','nama','status','pesan','waktu'], ...]
--}}
@props(['pesan' => []])

<section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
    <h2 class="text-[16px] font-bold leading-6">Pesan Persetujuan Wadir 2 & PPK</h2>
    @forelse ($pesan as $p)
        @php
            $warna = match ($p['status']) {
                'Disetujui' => 'bg-[#e6f6ee] text-[#15965b]',
                'Revisi' => 'bg-[#f4e8fc] text-[#9b30e0]',
                'Ditolak' => 'bg-[#fef2f2] text-[#dc2626]',
                default => 'bg-[#f1f2f6] text-gray-500',
            };
        @endphp
        <div class="mt-3 rounded-xl border border-gray-200 bg-[#fbfcfd] p-4">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[13px] font-bold text-gray-900">{{ $p['pihak'] }} <span class="font-normal text-gray-500">· {{ $p['nama'] }}</span></p>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase {{ $warna }}">{{ $p['status'] }}</span>
            </div>
            <p class="mt-2 whitespace-pre-line text-[13px] leading-5 text-gray-800">{{ $p['pesan'] }}</p>
            <p class="mt-1 text-[11px] text-gray-500">{{ $p['waktu'] }}</p>
        </div>
    @empty
        <p class="mt-2 text-[13px] text-gray-500">Belum ada pesan dari Wadir 2 maupun PPK untuk termin ini.</p>
    @endforelse
</section>
