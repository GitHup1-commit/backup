{{--
    Formulir Usulan Pengadaan Unit - dipakai bersama oleh halaman Buat Permohonan dan Revisi Pengajuan.

    Variabel (opsional):
      $permohonan : data permohonan yang sudah ada. Bila diisi (mode revisi), kolom otomatis terisi nilai lama;
                    bila kosong (mode buat baru), kolom tampil kosong dengan teks contoh.
--}}

@php
    /* Kelas Tailwind bersama untuk semua kolom isian agar tampilannya seragam */
    $kelasInput = 'h-[41px] w-full rounded-lg border border-gray-200 bg-white px-3 text-[14px] text-gray-900 placeholder-gray-500 outline-none transition focus:border-tosca-400 focus:ring-2 focus:ring-tosca-400/20';
    $kelasLabel = 'mb-1.5 block text-[14px] font-semibold text-gray-900';
    $data = $permohonan ?? [];
    $nilaiAnggaranAwal = preg_replace(
    '/\D+/',
    '',
    (string) old('nilai_anggaran', $data['nilai_anggaran'] ?? '')
);
@endphp

<!-- ===================== KARTU FORMULIR USULAN PENGADAAN UNIT ===================== -->
<section class="rounded-2xl border border-gray-100 bg-white p-[31px] shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
    <h2 class="mb-5 text-[18px] font-bold leading-6">Formulir Usulan Pengadaan Unit</h2>

    {{--
        Action: route unit.permohonan.store (baru) atau unit.permohonan.update (revisi/draf).
        Untuk revisi, tambahkan @method('PUT') di dalam form. enctype multipart/form-data wajib karena ada unggah berkas.
        Tombol "Simpan Draf" dan "Kirim Permohonan" membawa name="aksi" (nilai: draf / kirim) agar backend tahu tombol mana yang ditekan.
    --}}
    <form
    id="form-permohonan"
    method="POST"
    action="{{ isset($data['id'])
        ? route('unit.permohonan.update', $data['id'])
        : route('unit.permohonan.store') }}"
    enctype="multipart/form-data"
    class="space-y-[18px]"
>
    @csrf

    @if (isset($data['id']))
        @method('PUT')
    @endif

        <!-- Baris 1: dua kolom sejajar (Nomor Surat dan Judul Pengadaan) -->
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

            <!-- Grup isian: Nomor Surat Resmi Unit -->
            <div>
                <label for="nomor_surat" class="{{ $kelasLabel }}">Nomor Surat Resmi Unit *</label>
                <input id="nomor_surat" name="nomor_surat" type="text" required value="{{ old('nomor_surat', $data['no_surat'] ?? '') }}"
                       placeholder="Contoh: 021/UN1.FT/PBJ/2026" class="{{ $kelasInput }}">
            </div>

            <!-- Grup isian: Judul Pengadaan / Perihal -->
            <div>
                <label for="judul_pengadaan" class="{{ $kelasLabel }}">Judul Pengadaan / Perihal *</label>
                <input id="judul_pengadaan" name="judul_pengadaan" type="text" required value="{{ old('judul_pengadaan', $data['judul'] ?? '') }}"
                       placeholder="Masukkan perihal pengadaan barang / jasa" class="{{ $kelasInput }}">
            </div>
        </div>

        <!-- Baris 2: dua kolom sejajar (Asal Unit Pengusul dan Nilai Anggaran) -->
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

            <!-- Grup isian: Asal Unit Pengusul (otomatis dari data unit akun User Unit, tidak dapat diubah) -->
            <div>
                <label for="asal_unit" class="{{ $kelasLabel }}">Asal Unit Pengusul</label>
                <input id="asal_unit" type="text" readonly
                       value="{{ auth()->user()?->unit?->Nama_unit ?: (auth()->user()?->Asal_unit ?: '-') }}"
                       class="{{ $kelasInput }} cursor-default bg-[#f6f8fa] text-gray-700">
                <p class="mt-1.5 text-[11px] text-gray-500">Terisi otomatis dari unit akun Anda.</p>
            </div>

            <!-- Grup isian: Nilai Anggaran (tidak wajib) -->
            
{{-- Grup isian: Nilai Anggaran --}}
<div>
    <label for="nilai_anggaran_display" class="{{ $kelasLabel }}">
        Nilai Anggaran
    </label>

    <div class="flex h-[41px] w-full overflow-hidden rounded-lg border border-gray-200 bg-white transition focus-within:border-tosca-400 focus-within:ring-2 focus-within:ring-tosca-400/20">

        <span class="flex items-center border-r border-gray-200 bg-gray-50 px-3 text-sm font-medium text-gray-600">
            Rp
        </span>

        {{-- Input yang dilihat dan diketik pengguna --}}
        <input
            id="nilai_anggaran_display"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            value="{{ $nilaiAnggaranAwal !== '' ? number_format((int) $nilaiAnggaranAwal, 0, ',', '.') : '' }}"
            placeholder="Contoh: 200.000.000"
            class="h-full w-full border-0 bg-transparent px-3 text-[14px] text-gray-900 outline-none"
        >

        {{-- Nilai asli yang dikirim ke backend --}}
        <input
            type="hidden"
            id="nilai_anggaran"
            name="nilai_anggaran"
            value="{{ $nilaiAnggaranAwal }}"
        >
    </div>

    @error('nilai_anggaran')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>


        </div>

        <!-- Baris 3: dua kolom sejajar (Tujuan & alasan kebutuhan, Dokumen spesifikasi) -->
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <div>
            <label for="alasan_kebutuhan" class="{{ $kelasLabel }}">Tujuan &amp; Alasan Kebutuhan Pengadaan *</label>
            <textarea id="alasan_kebutuhan" name="alasan_kebutuhan" rows="4" required placeholder="Jelaskan urgensi, deskripsi singkat, dan perkiraan manfaat dari pengadaan ini..."
                      class="{{ $kelasInput }} h-[99px] resize-y py-2.5">{{ old('alasan_kebutuhan', $data['deskripsi'] ?? '') }}</textarea>
        </div>

        

{{-- Baris 4: unggah tiga kategori dokumen --}}
<div class="space-y-3">
            <!-- Satu isian "Dokumen Spesifikasi": dapat memilih lebih dari satu file sekaligus -->
            <x-unggah-berkas name="dokumen_spesifikasi" label="Dokumen Spesifikasi" accept=".pdf,.xlsx,.docx,.zip"
                             petunjuk="Boleh lebih dari satu berkas (mis. RAB, KAK, spesifikasi teknis) · PDF, XLSX, DOCX, ZIP · Maks. 10 MB per berkas" />

            @if (! empty($data['dokumen']) && count($data['dokumen']))
                <div class="rounded-xl border border-gray-200 bg-white p-4">
                    <p class="mb-2 text-[12px] font-semibold text-gray-700">Dokumen tersimpan</p>
                    <ul class="space-y-2">
                        @foreach ($data['dokumen'] as $dok)
                            <li class="flex items-center justify-between gap-3 rounded-lg bg-[#f6f8fa] px-3 py-2 text-[13px]">
                                <span class="flex min-w-0 items-center gap-2 text-gray-800">
                                    <svg class="h-4 w-4 shrink-0 text-tosca-600" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                                    <span class="truncate">{{ basename($dok->File_path) }}</span>
                                </span>
                                <label class="flex shrink-0 items-center gap-1.5 text-[12px] text-[#b4232c]">
                                    <input type="checkbox" name="hapus_dokumen[]" value="{{ $dok->Id_dokumen }}" class="h-3.5 w-3.5 accent-[#b4232c]"> Hapus
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

        </div>
        </div>

        <!-- Baris tombol aksi di ujung kanan bawah form (di luar grid dua kolom): Simpan Draf (outline) dan Kirim Permohonan (tosca gelap) -->
        <div class="flex justify-end gap-3 !pt-[14px]">
            <button type="submit" name="aksi" value="draf" data-konfirmasi="Permohonan disimpan sebagai draf dan belum dikirim. Anda dapat melanjutkannya nanti."
                    class="h-[41px] rounded-lg border border-gray-200 bg-white px-6 text-[14px] font-semibold text-gray-500 transition hover:bg-gray-50">Simpan Draf</button>
            <button type="submit" name="aksi" value="kirim" data-konfirmasi="Permohonan akan dikirim ke Wadir 2 dan PPK untuk persetujuan awal. Setelah dikirim, permohonan tidak dapat diubah kecuali dikembalikan untuk revisi."
                    class="h-[41px] rounded-lg bg-tosca-900 px-6 text-[14px] font-semibold text-white transition hover:bg-tosca-800">Kirim Permohonan</button>
        </div>
    </form>
</section>


@push('skrip')
<script>

    // Format otomatis nominal Rupiah.
const inputNominal = document.getElementById('nilai_anggaran_display');
const nominalAsli = document.getElementById('nilai_anggaran');
const formPermohonan = document.getElementById('form-permohonan');

if (inputNominal && nominalAsli) {

    const formatRupiah = (angka) => {
        const angkaBersih = angka.replace(/\D/g, '');

        return angkaBersih.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    };

    inputNominal.addEventListener('input', function () {

        const angkaBersih = this.value.replace(/\D/g, '');

        this.value = formatRupiah(angkaBersih);

        // Hidden input menyimpan angka tanpa titik.
        nominalAsli.value = angkaBersih;
    });

    // Sinkronisasi ketika form dikirim.
    if (formPermohonan) {
        formPermohonan.addEventListener('submit', function () {
            nominalAsli.value = inputNominal.value.replace(/\D/g, '');
        });
    }
}
</script>
@endpush

