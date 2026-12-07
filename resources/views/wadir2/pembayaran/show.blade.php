@extends('layouts.'.$prefixRute)

@section('judul_halaman', 'Persetujuan Paket Pembayaran')
@section('menu_aktif', $menuAktif ?? 'pembayaran')
@section('url_kembali', $urlKembali ?? route($prefixRute.'.pembayaran.index'))
@section('breadcrumb_ekstra', 'Persetujuan Paket Pembayaran')
@section('pil_ta_abu', '1')

@section('konten')

{{--
    Variabel dari Wadir2\PembayaranController@show:
      $paket : id, judul, kode, unit, nilai, vendor, ppk, catatan,
               informasi[] (pasangan [label, isi]), dokumen[] (judul, berkas, tipe, ukuran, tanggal),
               wadir2{judul,subjudul,status,penanggung_jawab,waktu}, perencanaan{...sama...}, bisa_memutuskan (bool)
               - lihat App\Support\Wadir2\DataPembayaran::cari()
--}}

<!-- ===================== GRID SPLIT: KIRI (paket + dokumen) | KANAN (informasi paket + status) ===================== -->
<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_366px]">

    <!-- ---------- KOLOM KIRI ---------- -->
    <div class="space-y-6">

        <!-- Kartu ringkasan paket: judul, kode, grid 2 kolom (Unit / Nilai Pengadaan / Vendor / PPK), dan kotak informasi biru -->
        <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[18px] font-bold leading-6">{{ $paket['judul'] }}</h2>
            <p class="mt-[3px] text-[11px] leading-4 text-gray-500">{{ $paket['kode'] }}</p>

            <dl class="mt-[15px] grid grid-cols-1 gap-x-6 gap-y-[14px] md:grid-cols-2">
                <div>
                    <dt class="text-[12px] leading-4 text-gray-500">Unit</dt>
                    <dd class="mt-[7px] text-[14px] leading-5 text-gray-900">{{ $paket['unit'] }}</dd>
                </div>
                <div>
                    <dt class="text-[12px] leading-4 text-gray-500">Nilai Pengadaan</dt>
                    <dd class="mt-[7px] text-[14px] leading-5 text-gray-900">{{ $paket['nilai'] }}</dd>
                </div>
                <div>
                    <dt class="text-[12px] leading-4 text-gray-500">Vendor</dt>
                    <dd class="mt-[7px] text-[14px] leading-5 text-gray-900">{{ $paket['vendor'] }}</dd>
                </div>
                <div>
                    <dt class="text-[12px] leading-4 text-gray-500">PPK</dt>
                    <dd class="mt-[7px] text-[14px] leading-5 text-gray-900">{{ $paket['ppk'] }}</dd>
                </div>
            </dl>

            <!-- Kotak informasi biru: aturan alur persetujuan -->
            <div class="mt-5 flex items-center gap-3 rounded-lg bg-[#e8f1fd] px-[18px] py-[14px] text-[13px] leading-5 text-[#3b6fe0]">
                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                </svg>
                {{ $paket['catatan'] }}
            </div>
        </section>

        <!-- Kartu Dokumen Paket Pembayaran: satu kartu per berkas dengan tautan "Lihat / Unduh" di kanan -->
        <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6">Dokumen Paket Pembayaran</h2>

            <ul class="mt-[17px] space-y-[11px]">
                <!-- MULAI LOOP: Dokumen paket pembayaran dari database (satu iterasi = satu berkas: Invoice, Kontrak / SPK, Dokumen Pendukung) -->
                @foreach ($paket['dokumen'] as $dokumen)
                    <li class="flex h-[61px] items-center gap-3 rounded-lg border border-gray-200 bg-[#f6f9fa] px-[15px]">
                        <!-- Ikon dokumen bercentang -->
                        <svg class="h-[18px] w-[18px] shrink-0 text-brand-800" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9zM9.5 15l1.8 1.8 3.4-3.6" />
                        </svg>
                        <div class="min-w-0 flex-1">
                            <!-- Jenis dokumen (tebal) lalu nama berkas · tipe · ukuran · tanggal (kecil, abu-abu) -->
                            <p class="text-[13px] font-bold leading-4">{{ $dokumen['judul'] }}</p>
                            <p class="mt-[3px] truncate text-[11.5px] leading-4 text-gray-500">{{ $dokumen['berkas'] }} · {{ $dokumen['tipe'] }} · {{ $dokumen['ukuran'] }} · {{ $dokumen['tanggal'] }}</p>
                        </div>
                        {{-- Tautan lihat/unduh berkas (route berkas.unduh) --}}
                        <a href="{{ $dokumen['url'] ?? '#' }}" class="shrink-0 text-[12px] font-bold text-tosca-400 transition hover:underline">Lihat / Unduh</a>
                    </li>
                @endforeach
                <!-- AKHIR LOOP: Dokumen paket pembayaran -->
            </ul>
        </section>
    </div>

    <!-- ---------- KOLOM KANAN ---------- -->
    <div class="space-y-[24px]">

        <!-- Kartu Informasi Paket: tabel label (abu-abu) dan nilai (tebal) -->
        <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6">Informasi Paket</h2>

            <dl class="mt-[12px] space-y-[9px]">
                <!-- MULAI LOOP: Baris informasi paket (ID Paket, Kontrak, Persetujuan PPK, Catatan PPK, Waktu Review, Status Anda) -->
                @foreach ($paket['informasi'] as [$label, $isi])
                    <div class="grid grid-cols-[116px_1fr] gap-x-3">
                        <dt class="text-[13px] leading-5 text-gray-500">{{ $label }}</dt>
                        <dd class="text-[13.5px] font-medium leading-5 text-gray-900">{{ $isi }}</dd>
                    </div>
                @endforeach
                <!-- AKHIR LOOP: Baris informasi paket -->
            </dl>
        </section>

        {{--
            Dua kartu status persetujuan pembayaran: Wadir 2 dan PPK.
            Backend hanya mengisi status (menunggu | disetujui | ditolak | revisi), penanggung jawab, dan waktu;
            warna kartu dan teks lencana ditentukan otomatis oleh komponen x-unit.kartu-persetujuan.
        --}}
        <!-- Kartu status Wadir 2 -->
        <x-unit.kartu-persetujuan
            :judul="$paket['wadir2']['judul']"
            :subjudul="$paket['wadir2']['subjudul']"
            :status="$paket['wadir2']['status']"
            :penanggung-jawab="$paket['wadir2']['penanggung_jawab']"
            :waktu="$paket['wadir2']['waktu']"
            kelas-kolom="grid-cols-[133px_1fr]" />

        <!-- Kartu status Perencanaan atau PPK pada detail tracking -->
        @php $statusKedua = $paket[$kartuKedua ?? 'perencanaan']; @endphp
        <x-unit.kartu-persetujuan
            :judul="$statusKedua['judul']"
            :subjudul="$statusKedua['subjudul']"
            :status="$statusKedua['status']"
            :penanggung-jawab="$statusKedua['penanggung_jawab']"
            :waktu="$statusKedua['waktu']"
            kelas-kolom="grid-cols-[133px_1fr]" />

        <div class="flex items-start gap-2 rounded-lg bg-[#eef5ff] px-4 py-3 text-[13px] text-[#1d4ed8]">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="10" r="8"/><path d="M10 9v5M10 6.5v.01"/></svg>
            <span>Paket diteruskan ke PPBJ untuk perintah bayar hanya setelah PPK DAN Wadir 2 mengunggah memo persetujuan. Keputusan kedua peran bersifat independen.</span>
        </div>

        <!--
            Area aksi Wadir 2 / PPK: persetujuan pembayaran = mengunggah Memo Persetujuan (FR-24).
            Bila ada yang perlu diperbaiki, paket dapat dikembalikan ke PPBJ dengan catatan.
        -->
        @if (in_array($prefixRute, ['wadir2', 'ppk'], true) && $paket['bisa_memutuskan'] && ! isset($pengajuan))
            <form id="form-memo-bayar" method="POST" action="{{ route($prefixRute.'.pembayaran.keputusan', $paket['id']) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="paket_id" value="{{ $paket['id'] }}">
                <input type="hidden" name="keputusan" value="setuju">
                <button type="button" data-buka-modal="modal-memo"
                        class="h-10 w-full rounded-lg bg-tosca-900 text-[14px] font-semibold text-white transition hover:bg-tosca-800">Unggah Memo Persetujuan</button>
                @error('memo_persetujuan') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
                @error('keputusan') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
                <x-wadir2.modal-memo :action="route($prefixRute.'.pembayaran.keputusan', $paket['id'])" />
            </form>

            <details class="rounded-xl border border-gray-200 bg-white p-4">
                <summary class="cursor-pointer text-[13px] font-semibold text-gray-700">Kembalikan ke PPBJ (perlu revisi)</summary>
                <form method="POST" action="{{ route($prefixRute.'.pembayaran.keputusan', $paket['id']) }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="hidden" name="paket_id" value="{{ $paket['id'] }}">
                    <input type="hidden" name="keputusan" value="revisi">
                    <textarea name="alasan_persetujuan" rows="3" required placeholder="Tuliskan bagian yang perlu diperbaiki"
                              class="w-full rounded-lg border border-gray-200 p-3 text-[13px] outline-none focus:border-tosca-900">{{ old('alasan_persetujuan') }}</textarea>
                    @error('alasan_persetujuan') <p class="text-[12px] text-red-600">{{ $message }}</p> @enderror
                    <button type="submit" class="h-9 w-full rounded-lg border border-[#d4515f] text-[13px] font-semibold text-[#b4232c] transition hover:bg-[#fde1df]">Kembalikan ke PPBJ</button>
                </form>
            </details>
        @endif
    </div>
</div>

@endsection
