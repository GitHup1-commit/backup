@extends('layouts.ppbj')

@section('judul_halaman', 'Unggah Kontrak & SPK')
@section('menu_aktif', 'kontrak')
@section('url_kembali', route('ppbj.kontrak.show', $kontrak['id']))
@section('breadcrumb_ekstra', 'Unggah / Edit Kontrak & SPK')

@section('konten')

{{--
    Unggah / Edit Kontrak & SPK (dibuka dari tombol "Unggah Dokumen" pada Detail Kontrak berstatus tinjauan).
    Variabel dari Ppbj\KontrakController@edit:
      $kontrak : ringkasan pengadaan (judul, kode, unit, nilai, ppk, pengadaan_id) - lihat App\Support\Ppbj\DataPpbj::detailKontrak()
      $form    : nilai awal field Data Dokumen dan opsi dropdown - lihat DataPpbj::formKontrak()

    Action: route('ppbj.kontrak.update', $kontrak['id']).
    Satu form multipart membungkus zona unggah dan Data Dokumen. Field: dokumen_resmi (file pdf/xlsx/jpg maks 10 MB), nomor_dokumen,
    nomor_pengadaan (otomatis), nilai, status, tanggal_terbit, target_pengiriman, tanggal_pengingat. Validasi ulang di server.
--}}

@php
    $kelasIsian = 'h-[44px] w-full rounded-lg border border-gray-200 bg-white px-3 text-[13px] text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20';
    $ikonChevron = 'M5.25 7.5h9.5L10 13.25 5.25 7.5z';
@endphp

<form data-konfirmasi="Kontrak/SPK paket {{ $form['nomor_pengadaan'] ?? '' }} akan diterbitkan beserta jadwal termin dan pengingat H-2. Paket lanjut ke tahap pengiriman barang." method="POST" action="{{ route('ppbj.kontrak.update', $kontrak['id']) }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="kontrak_id" value="{{ $kontrak['id'] }}">

    <!-- ===================== BARIS ATAS: RINGKASAN PENGADAAN (kiri) + DOKUMEN RESMI (kanan) ===================== -->
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
        <!-- Tombol "Lihat Pengadaan" membuka Metode Pengadaan terkait -->
        <x-ppbj.kartu-pengadaan :data="$kontrak" label-tombol="Lihat Pengadaan" :url="route('ppbj.pengadaan.show', $kontrak['pengadaan_id'])" />

        <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6">Dokumen Resmi *</h2>
            <div class="mt-4">
                <x-ppbj.zona-unggah name="dokumen_resmi" judul="Unggah Surat Kontrak / SPK / Surat Pesanan / Kwitansi" :wajib="empty($kontrak['dokumen'])" />
                @if (! empty($kontrak['dokumen']))
                    <p class="mt-2 text-[11px] text-gray-500">Dokumen tersimpan: {{ $kontrak['dokumen'][0]['nama'] ?? '-' }}. Unggah berkas baru hanya bila ingin mengganti.</p>
                @endif
            </div>
        </section>
    </div>

    <!-- ===================== KARTU DATA DOKUMEN ===================== -->
    <section class="mt-6 rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="text-[16px] font-bold leading-6">Data Dokumen</h2>

        <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2">

            <div>
                <label for="nomor_dokumen" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Nomor Dokumen *</label>
                <input id="nomor_dokumen" name="nomor_dokumen" type="text" required value="{{ $form['nomor_dokumen'] }}" class="{{ $kelasIsian }}">
            </div>

            <!-- Nomor Pengadaan: angka berurut yang diisi otomatis oleh sistem (tidak dapat diubah) -->
            <div>
                <label for="nomor_pengadaan" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Nomor Pengadaan</label>
                <input id="nomor_pengadaan" type="text" readonly value="{{ $form['nomor_pengadaan'] }}" class="{{ $kelasIsian }} cursor-default bg-[#f6f8fa] font-semibold">
                <p class="mt-1.5 text-[11px] text-gray-500">Diisi otomatis oleh sistem secara berurut.</p>
            </div>

            <div>
                <label for="jenis_dokumen" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Jenis Dokumen *</label>
                <select id="jenis_dokumen" name="jenis_dokumen" required class="{{ $kelasIsian }}">
                    @foreach ($form['opsi_jenis_dokumen'] as $opsi)
                        <option value="{{ $opsi }}" @selected($opsi === $form['jenis_dokumen'])>{{ $opsi }}</option>
                    @endforeach
                </select>
            </div>
            <p class="mt-6 text-[11px] leading-4 text-gray-500">Pilihan jenis: Surat Kontrak · SPK · Surat Pesanan · Kwitansi</p>

            <!-- Isian tanggal memakai pemilih tanggal bawaan peramban -->
            @foreach ([
                'tanggal_terbit'    => 'Tanggal Terbit *',
                'target_pengiriman' => 'Target Pengiriman *',
                'tanggal_pengingat' => 'Tanggal Pengingat *',
            ] as $nama => $label)
                <div>
                    <label for="{{ $nama }}" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">{{ $label }}</label>
                    <input id="{{ $nama }}" name="{{ $nama }}" type="date" required value="{{ $form[$nama] }}" class="{{ $kelasIsian }}">
                </div>
            @endforeach
        </div>
    </section>

    <!-- ===================== KARTU JADWAL TERMIN PEMBAYARAN (FR-20) ===================== -->
    <section class="mt-6 rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="text-[16px] font-bold leading-6">Jadwal Termin Pembayaran</h2>
        <p class="mt-1 text-[12px] text-gray-500">Pengingat H-2 dikirim otomatis ke PPBJ, PPK, dan Keuangan sebelum target pengiriman dan setiap jatuh tempo termin.</p>
        <div class="mt-4 overflow-hidden rounded-lg border border-gray-200">
            <div class="grid grid-cols-[70px_1fr_1fr_44px] bg-[#f6f8fa] px-3 py-2 text-[12px] font-semibold text-gray-600">
                <span>Termin</span><span>Nominal *</span><span>Jatuh Tempo *</span><span></span>
            </div>
            <div id="baris-termin">
                @foreach ($form['termin'] as $i => $t)
                    <div class="baris-termin grid grid-cols-[70px_1fr_1fr_44px] items-center gap-3 border-t border-gray-100 px-3 py-2">
                        <span class="nomor-termin text-[13px] font-semibold text-gray-700">{{ $i + 1 }}</span>
                        <input name="termin[{{ $i }}][nominal]" type="text" inputmode="numeric" required value="{{ $t['nominal'] ?? '' }}" placeholder="Rp" class="nominal-termin {{ $kelasIsian }}">
                        <input name="termin[{{ $i }}][tanggal]" type="date" required value="{{ $t['tanggal'] ?? '' }}" class="{{ $kelasIsian }}">
                        <button type="button" class="hapus-termin h-9 w-9 rounded-lg text-[18px] text-[#b4232c] hover:bg-[#fde1df]" aria-label="Hapus termin">&times;</button>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <button type="button" id="tambah-termin" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-tosca-900 px-3 text-[13px] font-semibold text-tosca-900 hover:bg-[#eef5f6]"><span class="text-[16px] leading-none">+</span> Tambah Termin</button>
            <p class="text-[12px] text-gray-600">Total termin: <span id="total-termin" class="font-bold text-tosca-900">Rp 0</span> <span class="text-gray-400">(harus sama dengan nilai paket {{ $form['nilai_paket'] }})</span></p>
        </div>
        @error('termin') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
        @error('termin.*') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
    </section>

    <!-- Tombol Batal (kembali ke Detail Kontrak) dan Kirim Kontrak -->
    <div class="mt-4 flex justify-end gap-3">
        <a href="{{ route('ppbj.kontrak.show', $kontrak['id']) }}" class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-6 text-[13px] font-semibold text-gray-800 transition hover:bg-gray-50">Batal</a>
        <button type="submit" class="h-10 rounded-lg bg-tosca-900 px-6 text-[13px] font-semibold text-white transition hover:bg-tosca-800">Kirim Kontrak</button>
    </div>
</form>

@push('skrip')
<script>
    // Termin pembayaran dinamis: tambah/hapus baris, penomoran ulang, dan total berjalan
    (function () {
        const wadah = document.getElementById('baris-termin');
        if (!wadah) return;
        const angka = v => Number(String(v || '').replace(/[^0-9]/g, ''));
        const nomori = () => wadah.querySelectorAll('.baris-termin').forEach((b, i) => {
            b.querySelector('.nomor-termin').textContent = i + 1;
            b.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/termin\[\d+\]/, `termin[${i}]`));
        });
        const hitung = () => {
            const total = [...wadah.querySelectorAll('.nominal-termin')].reduce((t, el) => t + angka(el.value), 0);
            document.getElementById('total-termin').textContent = 'Rp ' + total.toLocaleString('id-ID');
        };
        wadah.addEventListener('input', e => {
            if (e.target.classList.contains('nominal-termin')) {
                const n = angka(e.target.value);
                e.target.value = n ? n.toLocaleString('id-ID') : '';
            }
            hitung();
        });
        wadah.addEventListener('click', e => {
            if (!e.target.classList.contains('hapus-termin')) return;
            if (wadah.querySelectorAll('.baris-termin').length > 1) e.target.closest('.baris-termin').remove();
            nomori(); hitung();
        });
        document.getElementById('tambah-termin').addEventListener('click', () => {
            const baru = wadah.querySelector('.baris-termin').cloneNode(true);
            baru.querySelectorAll('input').forEach(el => el.value = '');
            wadah.appendChild(baru);
            nomori(); hitung();
        });
        hitung();
    })();
</script>
@endpush

@endsection
