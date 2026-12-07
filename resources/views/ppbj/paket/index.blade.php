@extends('layouts.ppbj')

@section('judul_halaman', 'Paket Pengadaan')
@section('menu_aktif', 'paket')

@section('konten')

{{--
    Pembentukan Paket Pengadaan (PPBJ, FR-16): setiap alokasi MAK dari permohonan yang memonya sudah lengkap
    dipecah menjadi satu atau beberapa paket menurut jenis pengadaan. Variabel dari Ppbj\PaketPengadaanController@index:
      $alokasi   : id, nomor_surat, judul, unit, mak, jenis_anggaran, nominal_alokasi, total_paket, sisa_anggaran, paket[]
      $opsiJenis : pilihan jenis pengadaan (master referensi)
      $ringkasan : kartu ringkasan
--}}

@php $rupiah = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp

<!-- ===================== GRID KARTU RINGKASAN ===================== -->
<section class="grid grid-cols-1 gap-4 md:grid-cols-3">
    @foreach ($ringkasan as $kartu)
        <div class="relative grid h-[96px] grid-cols-[84px_1fr] items-center overflow-hidden rounded-xl border border-gray-100 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <p class="pl-[26px] text-[48px] font-bold leading-none">{{ $kartu['jumlah'] }}</p>
            <p class="relative z-10 whitespace-pre-line pl-3 text-[16px] font-medium leading-[20px] text-gray-600">{{ $kartu['label'] }}</p>
            <svg class="pointer-events-none absolute bottom-0 right-0 h-[44px] w-[118px]" viewBox="0 0 118 44" fill="none" aria-hidden="true">
                <path d="M0 44 C40 42 72 35 118 0 L118 44 Z" fill="#57818d"/>
            </svg>
        </div>
    @endforeach
</section>

<!-- ===================== DAFTAR ALOKASI MAK + PAKET ===================== -->
<section class="mt-6 overflow-hidden rounded-xl border border-gray-100 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
    <div class="flex flex-wrap items-center justify-between gap-3 p-5">
        <div class="flex items-center gap-5">
            <h2 class="text-[20px] font-bold leading-7">Alokasi MAK Siap Dipaketkan</h2>
            <span class="rounded-md border border-[#cdd9e3] bg-[#ebf3f9] px-[14px] py-[3px] text-[14px] text-gray-600">Total: {{ $alokasi->count() }} Alokasi</span>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[1100px] table-fixed text-left">
            <colgroup>
                <col class="w-[250px]"><col><col class="w-[150px]"><col class="w-[150px]"><col class="w-[300px]">
            </colgroup>
            <thead class="bg-tosca-900 text-[13px] font-semibold uppercase text-white">
                <tr class="h-[53px]">
                    <th class="pl-5">Permohonan</th>
                    <th>MAK & Paket</th>
                    <th>Alokasi</th>
                    <th>Sisa</th>
                    <th>Bentuk Paket Baru</th>
                </tr>
            </thead>
            <tbody class="text-[13px]">
                @forelse ($alokasi as $a)
                    <tr class="border-b border-gray-100 align-top">
                        <td class="py-4 pl-5 pr-3">
                            <p class="font-bold leading-5">{{ $a['nomor_surat'] }}</p>
                            <p class="text-[12px] leading-4 text-gray-500">{{ $a['judul'] }}</p>
                            <p class="mt-1 text-[11px] text-gray-400">{{ $a['unit'] }}</p>
                        </td>
                        <td class="py-4 pr-3">
                            <p class="font-semibold leading-5 text-brand-800">{{ $a['mak'] }}</p>
                            <p class="text-[11px] text-gray-500">{{ $a['jenis_anggaran'] }}</p>
                            <ul class="mt-2 space-y-1.5">
                                @forelse ($a['paket'] as $paket)
                                    <li class="flex items-center gap-2">
                                        <a href="{{ route('ppbj.pengadaan.show', $paket['id']) }}" class="whitespace-nowrap font-semibold text-tosca-400 hover:underline">{{ $paket['kode'] }}</a>
                                        <span class="text-gray-600">{{ $paket['jenis'] }} · {{ $paket['nilai'] }}</span>
                                        <span class="rounded-md bg-[#f1f2f6] px-2 py-0.5 text-[11px] font-semibold text-gray-600">{{ $paket['status'] }}</span>
                                        @if ($paket['bisa_hapus'])
                                            <form method="POST" action="{{ route('ppbj.paket.destroy', $paket['id']) }}" onsubmit="return confirm('Hapus paket draf {{ $paket['kode'] }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[11px] font-semibold text-[#e5484d] hover:underline">Hapus</button>
                                            </form>
                                        @endif
                                    </li>
                                @empty
                                    <li class="text-[12px] text-gray-400">Belum ada paket.</li>
                                @endforelse
                            </ul>
                        </td>
                        <td class="py-4 pr-3 font-semibold">{{ $rupiah($a['nominal_alokasi']) }}</td>
                        <td class="py-4 pr-3 font-bold {{ $a['sisa_anggaran'] > 0 ? 'text-tosca-400' : 'text-gray-400' }}">{{ $rupiah($a['sisa_anggaran']) }}</td>
                        <td class="py-4 pr-5">
                            @if ($a['sisa_anggaran'] > 0)
                                <form method="POST" action="{{ route('ppbj.paket.store') }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="id_alokasi" value="{{ $a['id'] }}">
                                    <select name="jenis_pengadaan" required class="h-9 w-full rounded-lg border border-gray-200 bg-white px-2 text-[13px] outline-none focus:border-tosca-600">
                                        @foreach ($opsiJenis as $jenis)
                                            <option value="{{ $jenis }}">{{ $jenis }}</option>
                                        @endforeach
                                    </select>
                                    <div class="flex gap-2">
                                        <div class="flex h-9 min-w-0 flex-1 overflow-hidden rounded-lg border border-gray-200 focus-within:border-tosca-600">
                                            <span class="flex w-[38px] shrink-0 items-center justify-center bg-[#e9ecef] text-[12px] font-semibold text-gray-700">Rp</span>
                                            <input name="nominal" type="text" inputmode="numeric" required value="{{ number_format($a['sisa_anggaran'], 0, ',', '.') }}"
                                                   class="min-w-0 flex-1 bg-white px-2 text-[13px] outline-none">
                                        </div>
                                        <button type="submit" class="h-9 shrink-0 rounded-lg bg-tosca-900 px-4 text-[13px] font-semibold text-white transition hover:bg-tosca-800">Bentuk</button>
                                    </div>
                                </form>
                            @else
                                <span class="inline-flex h-[25px] items-center rounded-lg bg-[#e4f7ee] px-3 text-[12px] font-bold text-[#15965b]">Alokasi tuntas</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="h-[66px]"><td colspan="5" class="px-5 text-center text-gray-500">Belum ada alokasi MAK yang memonya lengkap.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@endsection
