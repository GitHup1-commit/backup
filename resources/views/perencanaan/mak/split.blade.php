@extends('layouts.perencanaan')

@section('judul_halaman', 'Split MAK')
@section('menu_aktif', 'dashboard')
@section('url_kembali', route('perencanaan.permohonan.show', $split['id']))

@section('konten')

{{--
    Split MAK - Perencanaan memilih satu atau lebih Mata Anggaran Kegiatan untuk permohonan.
    Tidak ada pembagian nominal: batas anggaran memakai nilai permohonan yang diisi User Unit,
    dan PPBJ yang membagi nilai tersebut ke paket-paket pengadaan per MAK.
    Variabel: $split : id, status, kode_induk, total, opsi_mak[] (id, label, kategori), baris[] (mak_id, kode)
    Field: mak_alokasi[] (Id MAK, tidak boleh sama). Validasi ulang di server.
--}}

@php
    $rupiah = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $barisTampil = old('mak_alokasi')
        ? collect(old('mak_alokasi'))->map(fn ($id) => ['mak_id' => $id])->all()
        : ($split['baris'] ?: [['mak_id' => null]]);
    $kelasPilih = 'h-10 w-full appearance-none rounded-lg border border-gray-200 bg-white pl-3 pr-9 text-[13px] text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20';
@endphp

<form id="form-split" method="POST" action="{{ route('perencanaan.split-mak.store', $split['id']) }}" class="space-y-6"
      data-konfirmasi="Pilihan MAK untuk permohonan {{ $split['kode_induk'] }} akan disimpan. Anda masih dapat mengubahnya sebelum menekan Tetapkan MAK.">
    @csrf
    <input type="hidden" name="permohonan_id" value="{{ $split['id'] }}">

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
        </div>
    @endif

    <!-- Informasi permohonan: nilai anggaran berasal dari input User Unit (tidak dibagi di sini) -->
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-gray-100 bg-white px-6 py-5 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <div>
            <p class="text-[12px] font-medium uppercase text-gray-500">No Surat Permohonan</p>
            <p class="mt-1 text-[16px] font-bold text-gray-900">{{ $split['kode_induk'] }}</p>
        </div>
        <div class="text-right">
            <p class="text-[12px] font-medium uppercase text-gray-500">Nilai Anggaran Permohonan</p>
            <p class="mt-1 text-[20px] font-bold text-tosca-900">{{ $rupiah($split['total']) }}</p>
            <p class="text-[11px] text-gray-500">Diisi User Unit; pembagian ke paket dilakukan PPBJ</p>
        </div>
    </section>

    <!-- Daftar MAK terpilih -->
    <section class="rounded-2xl border border-gray-100 bg-white px-6 py-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-[16px] font-bold leading-6 text-brand-800">Mata Anggaran Kegiatan (MAK)</h2>
                <p class="mt-1 text-[12px] text-gray-500">Pilih satu atau lebih MAK yang membiayai permohonan ini.</p>
            </div>
            <button type="button" id="tambah-mak" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-tosca-900 px-3 text-[13px] font-semibold text-tosca-900 hover:bg-[#eef5f6]">
                <span class="text-[16px] leading-none">+</span> Tambah MAK
            </button>
        </div>

        <div id="daftar-mak" class="mt-4 space-y-3">
            @foreach ($barisTampil as $i => $baris)
                <div class="baris-mak grid grid-cols-[90px_1fr_40px] items-center gap-3 rounded-xl border border-gray-200 bg-[#fbfcfd] px-4 py-3">
                    <span class="label-mak text-[12px] font-semibold text-gray-700">MAK {{ $i + 1 }}</span>
                    <div class="relative">
                        <select name="mak_alokasi[]" required class="{{ $kelasPilih }}">
                            <option value="">Pilih MAK</option>
                            @foreach ($split['opsi_mak'] as $opsi)
                                <option value="{{ $opsi['id'] }}" @selected((string) $opsi['id'] === (string) ($baris['mak_id'] ?? ''))>{{ $opsi['label'] }}</option>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </div>
                    <button type="button" class="hapus-mak h-9 w-9 rounded-lg text-[18px] text-[#b4232c] hover:bg-[#fde1df]" aria-label="Hapus MAK">&times;</button>
                </div>
            @endforeach
        </div>
        <p id="peringatan-duplikat" class="mt-3 hidden rounded-lg bg-[#fef2f2] px-3 py-2 text-[12px] text-[#b4232c]">MAK yang sama dipilih lebih dari sekali.</p>
    </section>

    <div class="flex justify-end gap-3">
        <a href="{{ route('perencanaan.permohonan.show', $split['id']) }}" class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-6 text-[13px] font-semibold text-gray-800 hover:bg-gray-50">Batal</a>
        <button type="submit" id="simpan-mak" class="h-10 rounded-lg bg-tosca-900 px-6 text-[13px] font-semibold text-white hover:bg-tosca-800 disabled:cursor-not-allowed disabled:opacity-50">Simpan MAK</button>
    </div>
</form>

@endsection

@push('skrip')
<script>
(() => {
    const wadah = document.getElementById('daftar-mak');
    const simpan = document.getElementById('simpan-mak');
    const peringatan = document.getElementById('peringatan-duplikat');
    const periksa = () => {
        const rows = [...wadah.querySelectorAll('.baris-mak')];
        rows.forEach((b, i) => b.querySelector('.label-mak').textContent = 'MAK ' + (i + 1));
        const nilai = rows.map(b => b.querySelector('select').value).filter(Boolean);
        const duplikat = new Set(nilai).size !== nilai.length;
        peringatan.classList.toggle('hidden', !duplikat);
        simpan.disabled = duplikat;
    };
    wadah.addEventListener('change', periksa);
    wadah.addEventListener('click', (e) => {
        if (!e.target.classList.contains('hapus-mak')) return;
        if (wadah.querySelectorAll('.baris-mak').length > 1) e.target.closest('.baris-mak').remove();
        periksa();
    });
    document.getElementById('tambah-mak').addEventListener('click', () => {
        const baru = wadah.querySelector('.baris-mak').cloneNode(true);
        baru.querySelector('select').value = '';
        wadah.appendChild(baru);
        periksa();
    });
    periksa();
})();
</script>
@endpush
