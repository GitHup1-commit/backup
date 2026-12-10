{{--
    Komponen unggah berkas standar SIMPATIK-PBJ (dipakai di semua halaman unggah).
    - Kotak putus-putus: klik atau seret berkas ke dalamnya
    - Boleh lebih dari satu berkas; pilihan berikutnya DITAMBAHKAN (tidak menimpa) dan dapat dihapus per berkas
    - Tidak ada tombol "simpan file" terpisah: berkas ikut terkirim saat form disimpan/dikirim
    Props:
      name     : nama field (dikirim sebagai name[])
      judul    : judul di dalam kotak
      petunjuk : teks kecil (format & ukuran)
      accept   : tipe berkas
      wajib    : minimal satu berkas wajib dipilih
      label    : label di atas kotak (opsional)
--}}
@props([
    'name',
    'judul' => 'Klik atau tarik berkas ke sini',
    'petunjuk' => 'Boleh lebih dari satu berkas · PDF, XLSX, JPG · Maks. 10 MB per berkas',
    'accept' => '.pdf,.xlsx,.jpg,.jpeg',
    'wajib' => false,
    'label' => null,
])

@php $idInput = 'unggah-' . \Illuminate\Support\Str::slug($name) . '-' . \Illuminate\Support\Str::random(4); @endphp

<div data-unggah-berkas {{ $attributes->merge(['class' => 'w-full']) }}>
    @if ($label)
        <label for="{{ $idInput }}" class="mb-2 block text-[12px] font-semibold leading-4 text-gray-800">{{ $label }}@if ($wajib) <span class="text-[#e5484d]">*</span>@endif</label>
    @endif
    <label for="{{ $idInput }}" data-zona
           class="flex min-h-[112px] cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-[#b9dfe0] bg-[#f3f9fb] px-5 py-5 text-center transition hover:border-tosca-600 hover:bg-[#eaf6f6]">
        <svg class="h-7 w-7 text-tosca-700" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z" /></svg>
        <span class="mt-2 text-[13px] font-bold leading-5 text-gray-900">{{ $judul }}</span>
        <span class="mt-1 text-[11px] leading-4 text-gray-500">{{ $petunjuk }}</span>
        <input id="{{ $idInput }}" type="file" name="{{ $name }}[]" multiple accept="{{ $accept }}" @required($wajib) class="sr-only">
    </label>
    <ul data-daftar class="mt-2 space-y-1.5"></ul>
    @error($name) <p class="mt-1.5 text-[12px] text-red-600">{{ $message }}</p> @enderror
    @error($name . '.*') <p class="mt-1.5 text-[12px] text-red-600">{{ $message }}</p> @enderror
</div>

@once
@push('skrip')
<script>
    // Unggah berkas standar: tambah (bukan timpa), hapus per berkas, dan seret-lepas
    document.querySelectorAll('[data-unggah-berkas]').forEach((wadah) => {
        const input = wadah.querySelector('input[type="file"]');
        const zona = wadah.querySelector('[data-zona]');
        const daftar = wadah.querySelector('[data-daftar]');
        let berkas = [];
        const ukuran = (b) => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
        const sinkron = () => {
            const dt = new DataTransfer();
            berkas.forEach((f) => dt.items.add(f));
            input.files = dt.files;
            daftar.innerHTML = '';
            berkas.forEach((f, i) => {
                const li = document.createElement('li');
                li.className = 'flex items-center justify-between gap-3 rounded-lg border border-[#cdeee9] bg-white px-3 py-2 text-[12px]';
                li.innerHTML = '<span class="flex min-w-0 items-center gap-2"><svg class="h-4 w-4 shrink-0 text-tosca-600" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg><span class="truncate text-gray-800"></span></span><span class="flex shrink-0 items-center gap-3"><span class="text-gray-500"></span><button type="button" class="font-semibold text-[#b4232c] hover:underline">Hapus</button></span>';
                li.querySelector('.truncate').textContent = f.name;
                li.querySelector('.text-gray-500').textContent = ukuran(f.size);
                li.querySelector('button').addEventListener('click', () => { berkas.splice(i, 1); sinkron(); });
                daftar.appendChild(li);
            });
        };
        const tambah = (files) => {
            Array.from(files).forEach((f) => { if (!berkas.some((x) => x.name === f.name && x.size === f.size)) berkas.push(f); });
            sinkron();
        };
        input.addEventListener('change', () => tambah(input.files));
        ['dragenter', 'dragover'].forEach((ev) => zona.addEventListener(ev, (e) => { e.preventDefault(); zona.classList.add('border-tosca-600', 'bg-[#eaf6f6]'); }));
        ['dragleave', 'drop'].forEach((ev) => zona.addEventListener(ev, (e) => { e.preventDefault(); zona.classList.remove('border-tosca-600', 'bg-[#eaf6f6]'); }));
        zona.addEventListener('drop', (e) => tambah(e.dataTransfer.files));
    });
</script>
@endpush
@endonce
