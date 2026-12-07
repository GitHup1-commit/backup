@extends('layouts.perencanaan')

@section('judul_halaman', 'Detail Permohonan')
@section('menu_aktif', 'dashboard')
@section('url_kembali', route('perencanaan.dashboard'))

@section('konten')

{{--
    Detail Permohonan Perencanaan - satu view untuk dua tampilan, ditentukan oleh $permohonan['status']:
      'diproses' / 'tinjauan' : Form Alokasi Anggaran (MAK) dapat diisi + tombol "Pembagian MAK" dan "Tetapkan MAK"
      'selesai'               : Lembar Rekomendasi & Aksi (dua memo dapat diunduh) + Form Alokasi Anggaran hanya-baca, tanpa tombol aksi
    Variabel dari Perencanaan\PermohonanController@show:
      $permohonan    : id, status, nomor_surat, unit_pengaju, judul, tujuan, total_anggaran, lampiran[], pengaju{nama,nip,inisial},
                       anggaran{jenis_anggaran,mata_anggaran,jumlah_alokasi}, memo[] (nama, ukuran) - lihat App\Support\Perencanaan\DataPerencanaan
      $jenisAnggaran : daftar pilihan "Jenis Anggaran"
--}}

@php $selesai = $permohonan['status'] === 'selesai'; @endphp

<!-- ===================== BARIS UTAMA: INFORMASI & LAMPIRAN (kiri) + IDENTITAS, REKOMENDASI & ANGGARAN (kanan) ===================== -->
<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_386px]">

    <!-- ---------- KOLOM KIRI (sama untuk semua status): Informasi Pengadaan + Lampiran Dokumen Pendukung ---------- -->
    <x-wadir2.informasi-pengadaan :permohonan="$permohonan" />

    <!-- ---------- KOLOM KANAN ---------- -->
    <div class="space-y-6">

        <!-- Kartu Identitas Pengaju (sama untuk semua status) -->
        <x-wadir2.identitas-pengaju :pengaju="$permohonan['pengaju']" />

       
@if ($selesai)
    {{-- Lembar Rekomendasi & Aksi --}}
    <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="border-b border-gray-200 pb-[14px] text-[16px] font-bold leading-6 text-brand-800">
            Lembar Rekomendasi &amp; Aksi
        </h2>

        <ul class="mt-4 space-y-[11px]">
            @forelse ($permohonan['memo'] as $memo)
                <li class="flex min-h-[58px] items-center gap-3 rounded-lg border border-gray-200 bg-[#f8fafc] px-[11px] py-2">
                    <span class="flex h-[36px] w-[36px] shrink-0 items-center justify-center rounded-lg bg-[#fde2e2] text-[#e5484d]">
                        <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                        </svg>
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="break-words text-[13px] font-bold leading-4">{{ $memo['nama'] }}</p>
                        <p class="text-[11px] leading-4 text-gray-500">{{ $memo['ukuran'] }}</p>
                    </div>

                    <a href="{{ $memo['url'] ?? '#' }}" class="flex h-[26px] shrink-0 items-center gap-1.5 rounded-md border border-gray-200 bg-white px-[11px] text-[12px] font-semibold text-gray-900 transition hover:bg-gray-50">
                        <svg class="h-[13px] w-[13px]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                        Unduh
                    </a>
                </li>
            @empty
                <li class="rounded-lg border border-dashed border-gray-300 p-4 text-center text-[13px] text-gray-500">
                    Belum ada dokumen rekomendasi.
                </li>
            @endforelse
        </ul>
    </section>
@endif

{{-- Info keputusan persetujuan awal: Wadir 2 & PPK (Perencanaan hanya menetapkan MAK) --}}
@foreach (['wadir2', 'ppk'] as $pihak)
    <x-unit.kartu-persetujuan
        :judul="$permohonan['persetujuan'][$pihak]['judul']"
        :subjudul="$permohonan['persetujuan'][$pihak]['subjudul']"
        :status="$permohonan['persetujuan'][$pihak]['status']"
        :penanggung-jawab="$permohonan['persetujuan'][$pihak]['penanggung_jawab']"
        :waktu="$permohonan['persetujuan'][$pihak]['waktu']" />
@endforeach

{{-- Kartu seluruh Alokasi Anggaran MAK --}}
<section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
    <h2 class="text-[16px] font-bold leading-6 text-brand-800">
        Alokasi Anggaran (MAK)
    </h2>

    @if (count($permohonan['alokasi'] ?? []) > 0)
        <div class="mt-4 space-y-3">
            @foreach ($permohonan['alokasi'] as $alokasi)
                <div class="rounded-lg border border-gray-200 bg-[#f8fafc] p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-[13px] font-bold text-gray-800">
                            Alokasi {{ $alokasi['urutan'] }}
                        </span>

                        <span class="rounded-md bg-[#e8f3f5] px-2 py-1 text-[11px] font-semibold text-tosca-900">
                            MAK
                        </span>
                    </div>

                    <div class="space-y-2">
                        <div>
                            <p class="text-[11px] font-semibold text-gray-500">Jenis Anggaran</p>
                            <p class="text-[13px] text-gray-900">
                                {{ $alokasi['jenis_anggaran'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-[11px] font-semibold text-gray-500">Mata Anggaran Kegiatan (MAK)</p>
                            <p class="text-[13px] text-gray-900">
                                {{ $alokasi['mata_anggaran'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-[11px] font-semibold text-gray-500">Jumlah Alokasi</p>
                            <p class="text-[15px] font-bold text-tosca-900">
                                Rp {{ $alokasi['jumlah_alokasi'] }}
                            </p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4 flex items-center justify-between border-t border-gray-200 pt-4">
            <span class="text-[13px] font-bold text-gray-800">Total Alokasi</span>
            <span class="text-[16px] font-bold text-tosca-900">
                Rp {{ $permohonan['total_alokasi'] }}
            </span>
        </div>
    @else
        <div class="mt-4 rounded-lg border border-dashed border-gray-300 p-5 text-center">
            <p class="text-[13px] font-semibold text-gray-700">
                Belum ada pembagian anggaran
            </p>
            <p class="mt-1 text-[12px] text-gray-500">
                Silakan lakukan pembagian anggaran melalui menu Pembagian MAK.
            </p>
        </div>
    @endif

    {{-- Tombol pembagian hanya tersedia jika permohonan belum selesai --}}
    @unless ($selesai)
        <a href="{{ route('perencanaan.split-mak.show', $permohonan['id']) }}"
           class="mt-5 flex h-10 w-full items-center justify-center rounded-lg border border-tosca-900 bg-white text-[14px] font-semibold text-tosca-900 transition hover:bg-[#e8f3f5]">
            Pembagian MAK
        </a>

        <form method="POST" action="{{ route('perencanaan.permohonan.keputusan', $permohonan['id']) }}" class="mt-3"
              onsubmit="return confirm('Tetapkan MAK dan teruskan permohonan ke Wadir 2 & PPK untuk memo?')">
            @csrf
            <input type="hidden" name="permohonan_id" value="{{ $permohonan['id'] }}">
            <button type="submit" @disabled(! $permohonan['alokasi_lengkap'])
                    class="h-10 w-full rounded-lg bg-tosca-900 text-[14px] font-semibold text-white transition hover:bg-tosca-800 disabled:cursor-not-allowed disabled:opacity-50">
                Tetapkan MAK
            </button>
            @unless ($permohonan['alokasi_lengkap'])
                <p class="mt-2 text-[12px] text-[#b26b00]">Lengkapi Pembagian MAK dulu: setiap alokasi wajib ber-MAK dan totalnya sama dengan nilai permohonan.</p>
            @endunless
            @error('keputusan') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
        </form>
    @endunless
</section>
    </div>
</div>


@endsection
