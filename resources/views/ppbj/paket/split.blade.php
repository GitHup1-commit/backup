@extends('layouts.ppbj')

@section('judul_halaman', 'Split Paket Pengadaan')
@section('menu_aktif', 'pengadaan')
@section('url_kembali', route('ppbj.pengadaan.index'))
@section('breadcrumb_ekstra', 'Split Paket')

@section('konten')

{{--
    Split Paket Pengadaan (FR-16): satu alokasi MAK dipecah menjadi beberapa paket.
    Setiap baris = satu paket (jenis pengadaan + nominal). Total paket tidak boleh melebihi sisa anggaran permohonan.
    Variabel: $alokasi (id, nomor_surat, judul, unit, mak, jenis_anggaran, nominal_alokasi, total_paket, sisa_anggaran, paket[]),
              $opsiJenis, $bisaUbah
--}}

@php
    $rupiah = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $kelasIsian = 'h-[40px] w-full rounded-lg border border-gray-200 bg-white px-3 text-[13px] text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20';
    $barisLama = old('paket', [['jenis' => '', 'nominal' => '']]);
@endphp

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">

    <div class="space-y-6">
        <!-- Informasi alokasi MAK -->
        <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6 text-brand-800">Informasi Alokasi MAK</h2>
            <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2">
                <div><dt class="text-[12px] font-medium uppercase text-gray-500">No Surat Permohonan</dt><dd class="mt-1 text-[14px] font-semibold text-gray-900">{{ $alokasi['nomor_surat'] }}</dd></div>
                <div><dt class="text-[12px] font-medium uppercase text-gray-500">Unit Pengusul</dt><dd class="mt-1 text-[14px] text-gray-900">{{ $alokasi['unit'] }}</dd></div>
                <div class="md:col-span-2"><dt class="text-[12px] font-medium uppercase text-gray-500">Judul Pengadaan</dt><dd class="mt-1 text-[14px] text-gray-900">{{ $alokasi['judul'] }}</dd></div>
                <div class="md:col-span-2"><dt class="text-[12px] font-medium uppercase text-gray-500">Mata Anggaran Kegiatan</dt><dd class="mt-1 text-[14px] font-semibold text-tosca-900">{{ $alokasi['mak'] }} <span class="font-normal text-gray-500">({{ $alokasi['jenis_anggaran'] }})</span></dd></div>
            </dl>
        </section>

        <!-- Paket yang sudah terbentuk dari alokasi ini -->
        <section class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <div class="flex items-center gap-3 p-5">
                <h2 class="text-[16px] font-bold leading-6 text-brand-800">Paket Terbentuk</h2>
                <span class="rounded-md border border-[#cdd9e3] bg-[#ebf3f9] px-3 py-0.5 text-[13px] text-gray-600">{{ count($alokasi['paket']) }} paket</span>
            </div>
            <table class="tabel-simpatik w-full text-left text-[13px]">
                <thead class="bg-[#064f5e] text-[12px] font-bold uppercase text-[#f9fafb]">
                    <tr><th class="px-5 py-3">Kode Paket</th><th class="px-3 py-3">Jenis</th><th class="px-3 py-3 text-right">Nominal</th><th class="px-3 py-3">Posisi</th><th class="px-5 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody>
                    @forelse ($alokasi['paket'] as $p)
                        <tr class="border-t border-gray-100">
                            <td class="px-5 py-3 font-bold text-[#172034]">{{ $p['kode'] }}</td>
                            <td class="px-3 py-3">{{ $p['jenis'] }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right">{{ $p['nilai'] }}</td>
                            <td class="px-3 py-3"><span class="inline-flex items-center gap-1.5 rounded-full bg-[#eef7f8] px-2.5 py-1 text-[12px] font-semibold text-tosca-900"><span class="h-1.5 w-1.5 rounded-full bg-tosca-600"></span>{{ $p['posisi'] }}</span></td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('ppbj.pengadaan.show', $p['id']) }}" class="inline-flex h-8 items-center rounded-md bg-tosca-900 px-3 text-[12px] font-semibold text-white hover:bg-tosca-800">Detail</a>
                                    @if ($p['bisa_hapus'])
                                        <form method="POST" action="{{ route('ppbj.paket.destroy', $p['id']) }}" data-konfirmasi="Paket draf {{ $p['kode'] }} ({{ $p['nilai'] }}) akan dihapus dan anggarannya kembali ke sisa permohonan.">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="inline-flex h-8 items-center rounded-md border border-[#f3c3c0] px-3 text-[12px] font-semibold text-[#b4232c] hover:bg-[#fde1df]">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-6 text-center text-gray-500">Belum ada paket dari alokasi ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <!-- Form Split Paket: baris dinamis jenis + nominal -->
        @if ($bisaUbah && $alokasi['sisa_anggaran'] > 0)
            <form id="form-split" data-konfirmasi="Paket baru akan dibuat untuk MAK {{ $alokasi['mak'] }} (permohonan {{ $alokasi['nomor_surat'] }}) dan berstatus draf PPBJ." method="POST" action="{{ route('ppbj.paket.split.simpan', $alokasi['id']) }}"
                  class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
                @csrf
                <div class="flex items-center justify-between">
                    <h2 class="text-[16px] font-bold leading-6 text-brand-800">Split Paket Baru</h2>
                    <button type="button" id="tambah-baris" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-tosca-900 px-3 text-[13px] font-semibold text-tosca-900 hover:bg-[#eef5f6]">
                        <span class="text-[16px] leading-none">+</span> Tambah Paket
                    </button>
                </div>
                <p class="mt-1 text-[12px] text-gray-500">Satu MAK dapat dipecah menjadi lebih dari satu paket. Jenis pengadaan ditetapkan di sini; metode, vendor, dan PPK dilengkapi di menu Pengadaan.</p>

                <div class="mt-4 overflow-hidden rounded-lg border border-gray-200">
                    <div class="grid grid-cols-[40px_1fr_1fr_44px] bg-[#f6f8fa] px-3 py-2 text-[12px] font-semibold text-gray-600">
                        <span>No</span><span>Jenis Pengadaan *</span><span>Nominal Paket *</span><span></span>
                    </div>
                    <div id="baris-paket">
                        @foreach ($barisLama as $i => $b)
                            <div class="baris grid grid-cols-[40px_1fr_1fr_44px] items-center gap-3 border-t border-gray-100 px-3 py-2">
                                <span class="nomor text-[13px] text-gray-500">{{ $i + 1 }}</span>
                                <select name="paket[{{ $i }}][jenis]" required class="{{ $kelasIsian }}">
                                    <option value="">Pilih jenis</option>
                                    @foreach ($opsiJenis as $o)
                                        <option value="{{ $o }}" @selected(($b['jenis'] ?? '') === $o)>{{ $o }}</option>
                                    @endforeach
                                </select>
                                <div class="relative">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[13px] text-gray-500">Rp</span>
                                    <input name="paket[{{ $i }}][nominal]" required inputmode="numeric" value="{{ $b['nominal'] ?? '' }}" placeholder="0" class="nominal {{ $kelasIsian }} pl-9">
                                </div>
                                <button type="button" class="hapus h-9 w-9 rounded-lg text-[18px] text-[#b4232c] hover:bg-[#fde1df]" aria-label="Hapus baris">&times;</button>
                            </div>
                        @endforeach
                    </div>
                </div>

                @if ($errors->any())
                    <div class="mt-3 rounded-lg bg-[#fef2f2] px-4 py-3 text-[13px] text-[#b4232c]">{{ $errors->first() }}</div>
                @endif

                <div class="mt-5 flex justify-end gap-3">
                    <a href="{{ route('ppbj.pengadaan.index') }}" class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-6 text-[13px] font-semibold text-gray-800 hover:bg-gray-50">Batal</a>
                    <button type="submit" id="simpan-split" class="h-10 rounded-lg bg-tosca-900 px-6 text-[13px] font-semibold text-white hover:bg-tosca-800 disabled:cursor-not-allowed disabled:opacity-50">Simpan Paket</button>
                </div>
            </form>
        @endif
    </div>

    <!-- Ringkasan alokasi -->
    <aside class="space-y-4">
        <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6 text-brand-800">Ringkasan Alokasi</h2>
            <p class="mt-1 text-[11px] text-gray-500">Batas anggaran = nilai permohonan User Unit, berlaku untuk seluruh MAK ({{ $alokasi['jumlah_mak'] }} MAK).</p>
            <dl class="mt-4 space-y-3 text-[14px]">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Nilai Anggaran (input User)</dt><dd class="whitespace-nowrap text-right font-semibold">{{ $rupiah($alokasi['nilai_permohonan']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Sudah Dipaketkan (semua MAK)</dt><dd class="whitespace-nowrap text-right font-semibold">{{ $rupiah($alokasi['total_paket_permohonan']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Paket Baru</dt><dd id="total-baru" class="whitespace-nowrap text-right font-semibold text-tosca-900">Rp 0</dd></div>
                <div class="flex justify-between gap-3 border-t border-gray-100 pt-3"><dt class="font-semibold text-gray-700">Sisa Anggaran</dt><dd id="sisa" data-sisa="{{ $alokasi['sisa_anggaran'] }}" class="whitespace-nowrap text-right text-[16px] font-bold text-tosca-900">{{ $rupiah($alokasi['sisa_anggaran']) }}</dd></div>
            </dl>
            <p id="peringatan-sisa" class="mt-3 hidden rounded-lg bg-[#fef2f2] px-3 py-2 text-[12px] text-[#b4232c]">Total paket baru melebihi sisa anggaran permohonan.</p>
            @if ($alokasi['sisa_anggaran'] <= 0)
                <p class="mt-3 rounded-lg bg-[#e6f6ee] px-3 py-2 text-[12px] text-[#15965b]">Anggaran permohonan sudah habis dipaketkan.</p>
            @endif
        </section>

        {{-- MAK tidak dipakai: anggaran cukup dipaketkan di MAK lain, agar permohonan tetap bisa selesai --}}
        @if (count($alokasi['paket']) === 0)
            <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
                <h2 class="text-[15px] font-bold leading-6 text-brand-800">MAK Tidak Dipakai?</h2>
                @if ($alokasi['tidak_dipakai'])
                    <p class="mt-1 text-[12px] text-gray-600">MAK ini ditandai <strong>tidak dipakai</strong>{{ $alokasi['catatan_alokasi'] ? ': ' . $alokasi['catatan_alokasi'] : '' }}.</p>
                    <form method="POST" action="{{ route('ppbj.paket.tidak-dipakai', $alokasi['id']) }}" class="mt-3"
                          data-konfirmasi="MAK {{ $alokasi['mak'] }} akan dipakai kembali dan perlu dibuatkan paket. Lanjutkan?">
                        @csrf
                        <input type="hidden" name="pakai_kembali" value="1">
                        <button class="h-9 w-full rounded-lg border border-tosca-900 text-[13px] font-semibold text-tosca-900 hover:bg-tosca-50">Pakai Kembali</button>
                    </form>
                @else
                    <p class="mt-1 text-[12px] text-gray-500">Tandai bila seluruh anggaran sudah dipaketkan di MAK lain. Permohonan tetap bisa selesai tanpa paket di MAK ini.</p>
                    <form method="POST" action="{{ route('ppbj.paket.tidak-dipakai', $alokasi['id']) }}" class="mt-3 space-y-2"
                          data-konfirmasi="MAK {{ $alokasi['mak'] }} akan ditandai tidak dipakai dan tidak dibuatkan paket. Lanjutkan?">
                        @csrf
                        <textarea name="catatan_alokasi" rows="2" required placeholder="Alasan, mis. anggaran sudah dipakai di MAK 525112"
                                  class="w-full rounded-lg border border-gray-200 px-3 py-2 text-[13px] outline-none focus:border-tosca-700">{{ old('catatan_alokasi') }}</textarea>
                        <button class="h-9 w-full rounded-lg bg-gray-700 text-[13px] font-semibold text-white hover:bg-gray-800">Tandai Tidak Dipakai</button>
                    </form>
                @endif
            </section>
        @endif
    </aside>
</div>

@endsection

@push('skrip')
<script>
(() => {
    const wadah = document.getElementById('baris-paket');
    if (!wadah) return;
    const tombolTambah = document.getElementById('tambah-baris');
    const tombolSimpan = document.getElementById('simpan-split');
    const sisaAwal = Number(document.getElementById('sisa').dataset.sisa || 0);
    const rp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
    const angka = v => Number(String(v || '').replace(/[^0-9]/g, ''));

    const nomori = () => wadah.querySelectorAll('.baris').forEach((b, i) => {
        b.querySelector('.nomor').textContent = i + 1;
        b.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/paket\[\d+\]/, `paket[${i}]`));
    });
    const hitung = () => {
        const total = [...wadah.querySelectorAll('.nominal')].reduce((t, el) => t + angka(el.value), 0);
        document.getElementById('total-baru').textContent = rp(total);
        document.getElementById('sisa').textContent = rp(sisaAwal - total);
        const lebih = total > sisaAwal;
        document.getElementById('peringatan-sisa').classList.toggle('hidden', !lebih);
        tombolSimpan.disabled = lebih || total <= 0;
    };
    wadah.addEventListener('input', e => {
        if (e.target.classList.contains('nominal')) {
            const n = angka(e.target.value);
            e.target.value = n ? n.toLocaleString('id-ID') : '';
        }
        hitung();
    });
    wadah.addEventListener('click', e => {
        if (!e.target.classList.contains('hapus')) return;
        if (wadah.querySelectorAll('.baris').length > 1) e.target.closest('.baris').remove();
        nomori(); hitung();
    });
    tombolTambah.addEventListener('click', () => {
        const baru = wadah.querySelector('.baris').cloneNode(true);
        baru.querySelectorAll('select, input').forEach(el => el.value = '');
        wadah.appendChild(baru);
        nomori(); hitung();
    });
    hitung();
})();
</script>
@endpush
