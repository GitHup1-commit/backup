{{--
    Modal Memo Persetujuan (Wadir 2 - Permohonan MAK): unggah berkas memo persetujuan PPK.
    Pemakaian: letakkan <x-wadir2.modal-memo /> DI DALAM <form id="form-mak" enctype="multipart/form-data">,
    sehingga berkas memo terkirim bersama field Form Alokasi Anggaran (mata_anggaran_kegiatan, jumlah_alokasi) dalam satu permintaan POST.
    Dibuka oleh tombol apa pun yang memakai atribut data-buka-modal="modal-memo".

    Props:
      action : alamat tujuan form. Kosong = belum ada route, pengiriman dicegah oleh skrip di bawah
      pesan  : true = tampilkan isian pesan wajib (name="alasan_persetujuan") di bawah berkas memo
--}}
@props(['action' => '', 'pesan' => false, 'labelPesan' => 'Pesan untuk PPBJ'])

<!-- ===================== MODAL MEMO PERSETUJUAN (disembunyikan secara default) ===================== -->
<div id="modal-memo" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/20" role="dialog" aria-modal="true" aria-labelledby="judul-modal-memo">
    <div class="flex min-h-full items-start justify-center px-4 pb-8 pt-[150px]">
        <div class="w-full max-w-[368px] rounded-2xl border border-gray-100 bg-white px-5 pb-5 pt-[18px] shadow-xl">

            <!-- Kepala modal: ikon, judul, subjudul, dan tombol tutup (X) -->
            <div class="flex items-start justify-between border-b border-gray-200 pb-[10px]">
                <div class="flex items-start gap-2.5">
                    <svg class="mt-0.5 h-[18px] w-[18px] shrink-0 text-brand-800" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zM19.5 14v4.75A2.25 2.25 0 0117.25 21h-11A2.25 2.25 0 014 18.75v-11A2.25 2.25 0 016.25 5.5H11" />
                    </svg>
                    <div>
                        <h2 id="judul-modal-memo" class="text-[15px] font-bold leading-5">Memo Persetujuan</h2>
                        <p class="text-[11px] leading-4 text-gray-500">Lakukan pengisian memo persetujuan PPK</p>
                    </div>
                </div>
                <button type="button" data-tutup-modal aria-label="Tutup" class="text-gray-600 transition hover:text-gray-900">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18" /></svg>
                </button>
            </div>

            {{--
                Simpan berkas (mis. Storage::putFile), tandai permohonan MAK berstatus selesai, lalu tampilkan sebagai "Memo_Peretujuan.pdf" pada Keputusan Persetujuan.
            --}}

            <!-- Unggah memo (komponen standar, boleh lebih dari satu berkas) -->
            <x-unggah-berkas class="mt-4" name="memo_persetujuan" judul="Unggah Memo Persetujuan" />

            @if ($pesan)
                <!-- Pesan yang akan ditampilkan kepada PPBJ bersama memo -->
                <label for="pesan_memo" class="mt-4 block text-[12px] font-semibold text-gray-800">{{ $labelPesan }} <span class="text-[#e5484d]">*</span></label>
                <textarea id="pesan_memo" name="alasan_persetujuan" rows="3" placeholder="Tulis pesan untuk PPBJ"
                          class="mt-1.5 w-full rounded-lg border border-gray-200 p-3 text-[13px] outline-none focus:border-tosca-900">{{ old('alasan_persetujuan') }}</textarea>
            @endif

            <!-- Pesan kesalahan validasi berkas: tersembunyi sampai ada berkas yang tidak valid atau belum dipilih -->
            <p id="galat-memo" class="mt-2 hidden items-center gap-1.5 rounded-md border border-[#f5c2c2] bg-[#fef2f2] px-2.5 py-[7px] text-[11px] font-semibold leading-4 text-[#e5484d]" role="alert">
                <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v4m0 4h.01"/></svg>
                <span id="teks-galat-memo"></span>
            </p>

            <p class="mt-[14px] text-[10px] leading-4 text-gray-500">Belum ada dokumen hasil. Kontrak belum diterbitkan pada tahap ini.</p>

            <!-- Tombol kirim: mengirim form MAK beserta berkas memo -->
            <button id="kirim-memo" type="submit" class="mt-3 h-[34px] w-full rounded-lg bg-tosca-900 text-[12px] font-semibold text-white transition hover:bg-tosca-800">Kirim Lembar Persetujuan</button>
        </div>
    </div>
</div>

@push('skrip')
<script>
    (function () {
        const modal = document.getElementById('modal-memo');
        const form = modal.closest('form');
        const input = modal.querySelector('input[name="memo_persetujuan[]"]');
        const pesan = document.getElementById('pesan_memo');
        const galat = document.getElementById('galat-memo');
        const teksGalat = document.getElementById('teks-galat-memo');

        const tampilkanGalat = (teks) => { teksGalat.textContent = teks; galat.classList.remove('hidden'); galat.classList.add('flex'); };
        const sembunyikanGalat = () => { galat.classList.add('hidden'); galat.classList.remove('flex'); };
        const buka = () => { modal.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); };
        const tutup = () => { modal.classList.add('hidden'); document.body.classList.remove('overflow-hidden'); sembunyikanGalat(); };

        // Tombol dengan data-buka-modal membuka modal; tombol X, Esc, atau klik di luar kotak menutupnya
        document.querySelectorAll('[data-buka-modal="modal-memo"]').forEach((el) => el.addEventListener('click', buka));
        modal.querySelectorAll('[data-tutup-modal]').forEach((el) => el.addEventListener('click', tutup));
        modal.addEventListener('click', (e) => { if (e.target === modal || e.target === modal.firstElementChild) tutup(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) tutup(); });
        input.addEventListener('change', sembunyikanGalat);

        form.addEventListener('submit', (e) => {
            // Berkas memo wajib dipilih sebelum form dikirim
            if (!input.files.length) {
                e.preventDefault();
                e.stopImmediatePropagation();
                tampilkanGalat('Berkas memo wajib dipilih.');
                return;
            }
            if (pesan && !pesan.value.trim()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                tampilkanGalat('Pesan untuk PPBJ wajib diisi.');
                pesan.focus();
                return;
            }

            // Field Form Alokasi Anggaran yang masih kosong: tutup modal agar pesan validasi browser terlihat
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                tutup();
                form.reportValidity();
                return;
            }

            @if ($action === '')
            e.preventDefault();
            @endif
        });
    })();
</script>
@endpush
