@extends('layouts.ppbj')

@section('judul_halaman', 'Metode Pengadaan')
@section('menu_aktif', 'dashboard')
@section('url_kembali', route('ppbj.dashboard'))
@section('breadcrumb_ekstra', 'Metode Pengadaan')

@section('konten')

{{--
    Pencatatan Metode Pengadaan - satu view untuk semua status, ditentukan oleh $pengadaan['status']:
      'diproses' / 'selesai' (default) : form dapat diisi (dropdown metode & jenis, anggaran akhir, vendor, catatan) + zona unggah Dokumen Resmi
      'revisi'                         : seperti default, DITAMBAH kartu "Permintaan Perbaikan" di paling atas
      'tinjauan'                       : hanya-baca; kotak informasi biru di atas, TANPA input unggah dan tanpa tombol Batal/Kirim
    Variabel dari Ppbj\PengadaanController@show:
      $pengadaan : id, status, judul, kode, unit, nilai, ppk, metode, opsi_metode[], jenis, opsi_jenis[], vendor, catatan,
                   dokumen_resmi{judul,keterangan}, revisi{diminta_oleh,peninjau,waktu,penanggung_jawab,catatan}|null
                   - lihat App\Support\Ppbj\DataPpbj::detailPengadaan()

    "Lihat Permohonan" (Detail Permohonan, PPBJ): JANGAN tulis ulang HTML-nya. Route ppbj.permohonan.show merender view yang sudah ada,
    setara dengan: @include('ppk.tracking.tahap.memo', DataTahap::memo() + ['tampilKeputusan' => true, 'layoutRole' => 'ppbj', ...])
    (tampilan sama dengan Detail Permohonan Wadir 2 / PPK: Informasi, Lampiran, Identitas Pengaju, Keputusan Persetujuan, Form Alokasi Anggaran).
--}}

@php
    // Hanya-baca saat paket sedang direviu (tinjauan) atau review sudah selesai (selesai)
    $hanyaBaca = in_array($pengadaan['status'], ['tinjauan', 'selesai'], true);
    $revisi = $pengadaan['status'] === 'revisi';

    $kelasIsian = 'h-[44px] w-full rounded-lg border border-gray-200 bg-white px-3 text-[13px] text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20 read-only:cursor-default read-only:bg-[#f6f8fa]';
@endphp

{{-- Kotak informasi biru (hanya status "tinjauan"): proses eksternal tidak dikerjakan di sistem ini --}}
<x-posisi-proses class="mb-4" :posisi="$pengadaan['posisi'] ?? null" :routing="$pengadaan['routing'] ?? null" />

@if ($hanyaBaca)
    <div class="mb-6 flex items-center gap-3 rounded-lg bg-[#eaf2fe] px-4 py-[14px] text-[13px] text-[#2f6fdd]" role="status">
        <svg class="h-[17px] w-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 11v5m0-8h.01"/></svg>
        <p>Pelaksanaan Inaproc / SPSE dilakukan DI LUAR SIMPATIK-PBJ.</p>
    </div>
@endif

{{-- Kartu Permintaan Perbaikan (hanya status "revisi"): siapa yang meminta, kapan, dan apa yang harus diperbaiki --}}
@if ($revisi)
    <section class="mb-6 rounded-2xl border border-gray-100 bg-white px-6 pb-5 pt-5 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="text-[16px] font-bold leading-6">Permintaan Perbaikan</h2>

        <dl class="mt-3 space-y-[11px]">
            <!-- MULAI LOOP: Baris permintaan perbaikan (diminta oleh, peninjau, tanggal & waktu, penanggung jawab, catatan revisi) -->
            @foreach ([
                'Diminta oleh'      => $pengadaan['revisi']['diminta_oleh'],
                'Peninjau'          => $pengadaan['revisi']['peninjau'],
                'Tanggal & Waktu'   => $pengadaan['revisi']['waktu'],
                'Penanggung Jawab'  => $pengadaan['revisi']['penanggung_jawab'],
                'Catatan Revisi'    => $pengadaan['revisi']['catatan'],
            ] as $label => $isi)
                <div class="grid grid-cols-[150px_1fr] gap-x-3 text-[13px] leading-5">
                    <dt class="text-gray-500">{{ $label }}</dt>
                    <dd class="font-medium text-gray-900">{{ $isi }}</dd>
                </div>
            @endforeach
            <!-- AKHIR LOOP: Baris permintaan perbaikan -->
        </dl>

        <!-- Peringatan merah: persetujuan dan tanda tangan tertahan selama revisi belum selesai -->
        <div class="mt-4 flex items-center gap-3 rounded-lg bg-[#fef0f0] px-4 py-[13px] text-[13px] text-[#d92d2d]" role="alert">
            <svg class="h-[17px] w-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v4m0 4h.01"/></svg>
            <p>Persetujuan dan tanda tangan tidak dapat diterapkan selama revisi belum diselesaikan.</p>
        </div>
    </section>
@endif

{{--
    Action: route('ppbj.pengadaan.update', $pengadaan['id']). Tombol "Simpan Draf" (aksi=simpan) atau "Kirim untuk Review" (aksi=kirim).
    Satu form multipart membungkus zona unggah dan form pencatatan. Field: pengadaan_id, metode_pengadaan, jenis_pengadaan,
    vendor, catatan, dokumen_resmi (file pdf/xlsx/jpg maks 10 MB). Validasi ulang di server.
    Pada status "tinjauan" tidak ada form: halaman hanya menampilkan data tersimpan.
--}}
@unless ($hanyaBaca)
<form method="POST" action="{{ route('ppbj.pengadaan.update', $pengadaan['id']) }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="pengadaan_id" value="{{ $pengadaan['id'] }}">
@endunless

    <!-- ===================== BARIS ATAS: RINGKASAN PENGADAAN (kiri) + DOKUMEN RESMI (kanan) ===================== -->
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">

        <!-- Tombol "Lihat Permohonan" membuka Detail Permohonan (view yang sudah ada, lihat catatan di atas) -->
        <x-ppbj.kartu-pengadaan :data="$pengadaan" label-tombol="Lihat Permohonan" :url="route('ppbj.permohonan.show', $pengadaan['id'])" />

        <!-- Kartu Dokumen Resmi: zona unggah (status default/revisi) atau dokumen tersimpan hanya-baca (status tinjauan) -->
        <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6">Dokumen Pengadaan @unless ($hanyaBaca)*@endunless</h2>

            @if ($hanyaBaca)
                <ul class="mt-4">
                    <x-ppbj.berkas :judul="$pengadaan['dokumen_resmi']['judul']" :keterangan="$pengadaan['dokumen_resmi']['keterangan']" :href="$pengadaan['dokumen_resmi']['url'] ?? '#'" />
                </ul>
            @else
                <div class="mt-4">
                    <x-ppbj.zona-unggah name="dokumen_resmi" judul="Input Dokumen Pengadaan" :wajib="! $revisi" />
                </div>
            @endif
        </section>
    </div>

    <!-- ===================== KARTU PENCATATAN METODE PENGADAAN ===================== -->
    <section class="mt-6 rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="text-[16px] font-bold leading-6">Pencatatan Metode Pengadaan</h2>

        <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2">

            <!-- Metode Pengadaan: diisi manual oleh PPBJ (pilihan dari Referensi Pengadaan) -->
            <div>
                <label for="metode_pengadaan" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Metode Pengadaan *</label>
                @if ($hanyaBaca)
                    <input id="metode_pengadaan" type="text" readonly value="{{ $pengadaan['metode'] }}" class="{{ $kelasIsian }}">
                @else
                    <div class="relative">
                        <select id="metode_pengadaan" name="metode_pengadaan" required class="{{ $kelasIsian }} appearance-none pr-9">
                            <option value="">Pilih metode pengadaan</option>
                            @foreach ($pengadaan['opsi_metode'] as $opsi)
                                <option value="{{ $opsi }}" @selected($opsi === old('metode_pengadaan', $pengadaan['metode']))>{{ $opsi }}</option>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-500" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M5.25 7.5h9.5L10 13.25 5.25 7.5z"/></svg>
                    </div>
                    @error('metode_pengadaan') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
                @endif
                <p class="mt-2 text-[11px] leading-4 text-gray-500">Jenis pengadaan: <span class="font-semibold text-gray-700">{{ $pengadaan['jenis'] }}</span> (ditetapkan saat pembentukan paket).</p>
            </div>

            <!-- Penugasan (FR-17): Penanggung jawab reviu sesuai nilai paket (Pengadaan Langsung / PP / PPK) + PPK penyetuju akhir -->
            @php
                $tipeSesuai = ['Langsung' => 'langsung', 'PP' => 'pp', 'PPK' => 'ppk'][$pengadaan['routing']] ?? 'ppk';
                $pjTerpilih = old('penanggung_jawab', $pengadaan['penanggung']);
                $keteranganTipe = ['langsung' => '< Rp50 juta', 'pp' => 'Rp50 – 200 juta', 'ppk' => '> Rp200 juta'];
            @endphp
            <div>
                <label for="penanggung_jawab" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Penanggung Jawab *</label>
                @if ($hanyaBaca)
                    <input id="penanggung_jawab" type="text" readonly value="{{ $pengadaan['penanggung_label'] }}" class="{{ $kelasIsian }}">
                @else
                    <select id="penanggung_jawab" name="penanggung_jawab" required data-penanggung class="{{ $kelasIsian }} appearance-none pr-9">
                        <option value="" disabled @selected($pjTerpilih === '')>Pilih penanggung jawab</option>
                        <optgroup label="Pengadaan Langsung ({{ $keteranganTipe['langsung'] }})">
                            <option value="langsung" @selected($pjTerpilih === 'langsung') @disabled($tipeSesuai !== 'langsung')>Pengadaan Langsung — PPBJ{{ $tipeSesuai !== 'langsung' ? ' (tidak sesuai nilai paket)' : '' }}</option>
                        </optgroup>
                        <optgroup label="PP — Pejabat Pengadaan ({{ $keteranganTipe['pp'] }})">
                            @forelse ($pengadaan['opsi_pp'] as $opsi)
                                <option value="pp:{{ $opsi['value'] }}" @selected($pjTerpilih === 'pp:' . $opsi['value']) @disabled($tipeSesuai !== 'pp')>PP — {{ $opsi['label'] }}{{ $tipeSesuai !== 'pp' ? ' (tidak sesuai nilai paket)' : '' }}</option>
                            @empty
                                <option disabled>Belum ada akun PP</option>
                            @endforelse
                        </optgroup>
                        <optgroup label="PPK — Pejabat Pembuat Komitmen ({{ $keteranganTipe['ppk'] }})">
                            @foreach ($pengadaan['opsi_ppk'] as $opsi)
                                <option value="ppk:{{ $opsi['value'] }}" @selected($pjTerpilih === 'ppk:' . $opsi['value']) @disabled($tipeSesuai !== 'ppk')>PPK — {{ $opsi['label'] }}{{ $tipeSesuai !== 'ppk' ? ' (tidak sesuai nilai paket)' : '' }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                    <p class="mt-2 text-[11px] leading-4 text-gray-500">Nilai paket {{ $pengadaan['pagu'] }} → <span class="font-semibold text-gray-700">{{ \App\Support\MetodePengadaan::labelRouting($pengadaan['routing']) }}</span>. Pilihan lain dinonaktifkan agar sesuai aturan percabangan nominal.</p>
                    @error('penanggung_jawab') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
                @endif
            </div>

            <!-- Khusus jalur PP (Rp50-200 jt): setelah direviu PP, paket direviu ulang oleh PPK yang dipilih di sini -->
            @if ($tipeSesuai === 'pp')
                <div>
                    <label for="id_ppk" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Penanggung Jawab Akhir (PPK) *</label>
                    @if ($hanyaBaca)
                        <input id="id_ppk" type="text" readonly value="{{ $pengadaan['ppk'] }}" class="{{ $kelasIsian }}">
                    @else
                        <select id="id_ppk" name="id_ppk" required class="{{ $kelasIsian }} appearance-none pr-9">
                            <option value="" disabled @selected(! $pengadaan['ppk_id'])>Pilih PPK</option>
                            @foreach ($pengadaan['opsi_ppk'] as $opsi)
                                <option value="{{ $opsi['value'] }}" @selected((int) old('id_ppk', $pengadaan['ppk_id']) === $opsi['value'])>{{ $opsi['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="mt-2 text-[11px] leading-4 text-gray-500">Muncul khusus jalur PP: setelah direviu PP, paket dikonfirmasi PPK ini.</p>
                        @error('id_ppk') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
                    @endif
                </div>
            @endif

            <div>
                <label for="vendor" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Vendor *</label>
                <input id="vendor" name="vendor" type="text" required value="{{ old('vendor', $pengadaan['vendor']) }}" @readonly($hanyaBaca) class="{{ $kelasIsian }}">
            </div>

            <div class="md:col-span-2">
                <label for="catatan" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Catatan</label>
                <textarea id="catatan" name="catatan" rows="3" @readonly($hanyaBaca)
                          class="min-h-[88px] w-full resize-none rounded-lg border border-gray-200 bg-white px-3 py-3 text-[13px] leading-5 text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20 read-only:cursor-default read-only:bg-[#f6f8fa]">{{ $pengadaan['catatan'] }}</textarea>
            </div>
        </div>
    </section>

    <!-- Indikator routing reviu (otomatis dari nilai pengadaan) -->
    @php
        $pesanRouting = [
            'Langsung' => 'Nilai pengadaan di bawah Rp50.000.000: diproses langsung tanpa reviu PP/PPK.',
            'PP' => 'Nilai pengadaan Rp50.000.000 s.d. Rp200.000.000: paket direviu PP, lalu dikonfirmasi PPK penanggung jawab akhir.',
            'PPK' => 'Nilai pengadaan lebih dari Rp200.000.000: paket wajib direviu PPK.',
        ];
    @endphp
    <div id="indikator-routing"
         class="mt-4 flex items-start gap-2 rounded-lg bg-[#eef5ff] px-4 py-3 text-[13px] text-[#1d4ed8]">
        <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="10" r="8"/><path d="M10 9v5M10 6.5v.01"/></svg>
        <span id="teks-routing">{{ $pesanRouting[$pengadaan['routing']] }}</span>
    </div>
    @error('id_pp') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror

    <!-- Tombol Batal (kembali ke dashboard) dan Kirim; disembunyikan pada status "tinjauan" -->
    @unless ($hanyaBaca)
        <div class="mt-4 flex justify-end gap-3">
            <a href="{{ route('ppbj.dashboard') }}" class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-6 text-[13px] font-semibold text-gray-800 transition hover:bg-gray-50">Batal</a>
            <button type="submit" name="aksi" value="simpan" formnovalidate data-konfirmasi="Perubahan paket disimpan sebagai draf. Paket belum dikirim ke mana pun." class="h-10 rounded-lg border border-tosca-900 bg-white px-6 text-[13px] font-semibold text-tosca-900 transition hover:bg-[#eef5f6]">Simpan Draf</button>
            <button type="submit" name="aksi" value="kirim" data-konfirmasi="{{ match ($pengadaan['routing'] ?? '') { 'PPK' => 'Paket akan dikirim ke PPK untuk direviu (nilai di atas Rp200 juta).', 'PP' => 'Paket akan dikirim ke PP untuk direviu (nilai Rp50–200 juta), lalu dikonfirmasi PPK penanggung jawab akhir.', 'Langsung' => 'Paket di bawah Rp50 juta: tanpa reviu, langsung lanjut ke tahap Kontrak/SPK.', default => 'Paket akan dikirim untuk direviu.' } }} Paket tidak dapat diubah selama direviu." class="h-10 rounded-lg bg-tosca-900 px-6 text-[13px] font-semibold text-white transition hover:bg-tosca-800">Kirim untuk Review</button>
        </div>
    @endunless

@unless ($hanyaBaca)
</form>
@endunless

@endsection


