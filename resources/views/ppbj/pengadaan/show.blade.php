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
      $pengadaan : id, status, judul, kode, unit, nilai, ppk, metode, opsi_metode[], jenis, opsi_jenis[], anggaran_akhir, vendor, catatan,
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
    anggaran_akhir, vendor, catatan, dokumen_resmi (file pdf/xlsx/jpg maks 10 MB). Validasi ulang di server.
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
            <h2 class="text-[16px] font-bold leading-6">Dokumen Resmi @unless ($hanyaBaca)*@endunless</h2>

            @if ($hanyaBaca)
                <ul class="mt-4">
                    <x-ppbj.berkas :judul="$pengadaan['dokumen_resmi']['judul']" :keterangan="$pengadaan['dokumen_resmi']['keterangan']" :href="$pengadaan['dokumen_resmi']['url'] ?? '#'" />
                </ul>
            @else
                <div class="mt-4">
                    <x-ppbj.zona-unggah name="dokumen_resmi" judul="Unggah Surat Kontrak / SPK / Surat Pesanan" :wajib="! $revisi" />
                </div>
            @endif
        </section>
    </div>

    <!-- ===================== KARTU PENCATATAN METODE PENGADAAN ===================== -->
    <section class="mt-6 rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="text-[16px] font-bold leading-6">Pencatatan Metode Pengadaan</h2>

        <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2">

            <!-- Metode Pengadaan: ditentukan otomatis dari nilai paket & jenis pengadaan (Perpres 46/2025) -->
            <div>
                <label for="metode_pengadaan" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Metode Pengadaan (otomatis)</label>
                <input id="metode_pengadaan" type="text" readonly value="{{ $pengadaan['metode'] }}" class="{{ $kelasIsian }} bg-gray-50"
                       data-nilai="{{ $pengadaan['nilai_dasar_metode'] }}" data-aturan='@json($pengadaan['aturan_metode'])'>
                <p id="keterangan_metode" class="mt-2 text-[11px] leading-4 text-gray-500">Ditentukan dari nilai paket dan jenis pengadaan: batas Pengadaan Langsung Barang/Jasa Lainnya Rp200 juta, Konstruksi Rp400 juta, Jasa Konsultansi Rp100 juta.</p>
            </div>

            <!-- Jenis Pengadaan: dropdown (Barang / Jasa) -->
            <div>
                <label for="jenis_pengadaan" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Jenis Pengadaan *</label>
                @if ($hanyaBaca)
                    <input id="jenis_pengadaan" type="text" readonly value="{{ $pengadaan['jenis'] }}" class="{{ $kelasIsian }}">
                @else
                    <div class="relative">
                        <select id="jenis_pengadaan" name="jenis_pengadaan" required class="{{ $kelasIsian }} appearance-none pr-9">
                            @foreach ($pengadaan['opsi_jenis'] as $opsi)
                                <option value="{{ $opsi }}" @selected($opsi === $pengadaan['jenis'])>{{ $opsi }}</option>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-500" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M5.25 7.5h9.5L10 13.25 5.25 7.5z"/></svg>
                    </div>
                @endif
            </div>

            <!-- Penugasan (FR-17): PPK penanggung jawab wajib; PP hanya bila routing "Direviu PP" (Rp50-200 jt) -->
            <div>
                <label for="id_ppk" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">PPK Penanggung Jawab *</label>
                @if ($hanyaBaca)
                    <input id="id_ppk" type="text" readonly value="{{ $pengadaan['ppk'] }}" class="{{ $kelasIsian }}">
                @else
                    <select id="id_ppk" name="id_ppk" required class="{{ $kelasIsian }} appearance-none pr-9">
                        <option value="" disabled @selected(! $pengadaan['ppk_id'])>Pilih PPK</option>
                        @foreach ($pengadaan['opsi_ppk'] as $opsi)
                            <option value="{{ $opsi['value'] }}" @selected((int) old('id_ppk', $pengadaan['ppk_id']) === $opsi['value'])>{{ $opsi['label'] }}</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div>
                <label for="id_pp" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Pejabat Pengadaan (PP)</label>
                @if ($hanyaBaca)
                    <input id="id_pp" type="text" readonly value="{{ $pengadaan['pp_nama'] }}" class="{{ $kelasIsian }}">
                @else
                    <select id="id_pp" name="id_pp" class="{{ $kelasIsian }} appearance-none pr-9">
                        <option value="">Tanpa PP (langsung ke PPK)</option>
                        @foreach ($pengadaan['opsi_pp'] as $opsi)
                            <option value="{{ $opsi['value'] }}" @selected((int) old('id_pp', $pengadaan['pp_id']) === $opsi['value'])>{{ $opsi['label'] }}</option>
                        @endforeach
                    </select>
                @endif
                <p id="keterangan_pp" class="mt-2 text-[11px] leading-4 text-gray-500">Hanya untuk nilai Rp50 juta s.d. Rp200 juta (routing "Direviu PP"). PPK tetap dipilih sebagai penanggung jawab kontrak & pembayaran.</p>
            </div>

            <div>
                <label for="anggaran_akhir" class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Anggaran Akhir</label>
                <input id="anggaran_akhir" name="anggaran_akhir" type="text" inputmode="numeric" value="{{ old('anggaran_akhir', $pengadaan['anggaran_akhir']) }}" placeholder="Pagu paket {{ $pengadaan['pagu'] }}" @readonly($hanyaBaca) class="{{ $kelasIsian }}">
            </div>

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

    <!-- Routing Pengadaan (otomatis dari nilai pengadaan): < Rp50 jt langsung, Rp50-200 jt PP, > Rp200 jt PPK -->
    @php
        $barisRouting = [
            'Langsung' => ['<Rp50.000.000', 'Pengadaan Langsung', 'Diproses sesuai kewenangan pengadaan langsung.'],
            'PP' => ['Rp50.000.000–Rp200.000.000', 'Direviu PP', 'Rentang nilai termasuk kedua batas.'],
            'PPK' => ['>Rp200.000.000', 'Direviu PPK', 'Peninjau wajib PPK.'],
        ];
    @endphp
    <section id="routing-pengadaan" class="mt-6 rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]"
             data-routing="{{ $pengadaan['routing'] }}" data-nilai="{{ $pengadaan['nilai_dasar_metode'] }}">
        <h2 class="text-[15px] font-bold text-gray-900">Routing Pengadaan</h2>
        <div class="mt-4 overflow-hidden rounded-lg border border-gray-100">
            <table class="w-full text-left text-[13px]">
                <thead class="bg-[#f6f8fa] text-[12px] text-gray-500">
                    <tr><th class="px-4 py-3 font-medium">Nilai Pengadaan</th><th class="px-4 py-3 font-medium">Routing Sistem</th><th class="px-4 py-3 font-medium">Keterangan</th></tr>
                </thead>
                <tbody>
                    @foreach ($barisRouting as $kunci => [$rentang, $label, $ket])
                        <tr data-baris-routing="{{ $kunci }}" class="border-t border-gray-100 {{ $pengadaan['routing'] === $kunci ? 'bg-[#e3f3f1]' : '' }}">
                            <td class="px-4 py-3 font-semibold text-tosca-900">{{ $rentang }}</td>
                            <td class="px-4 py-3 text-gray-800">{{ $label }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $ket }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Nilai Pengadaan</label>
                <input id="routing_nilai" type="text" readonly class="{{ $kelasIsian }}" value="Rp {{ number_format($pengadaan['nilai_dasar_metode'], 0, ',', '.') }}">
            </div>
            <div>
                <label class="mb-2 block text-[12px] font-medium leading-4 text-gray-800">Routing Otomatis</label>
                <input id="routing_label" type="text" readonly class="{{ $kelasIsian }}" value="{{ $barisRouting[$pengadaan['routing']][1] }}">
            </div>
        </div>

        <div class="mt-4 flex items-start gap-2 rounded-lg bg-[#eef5ff] px-4 py-3 text-[13px] text-[#1d4ed8]">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="10" r="8"/><path d="M10 9v5M10 6.5v.01"/></svg>
            <span id="routing_info">Reviewer ditentukan otomatis dari nilai pengadaan (anggaran akhir; bila kosong, pagu paket).</span>
        </div>
        <div id="routing_konflik" class="mt-3 hidden items-start gap-2 rounded-lg bg-[#fff6e5] px-4 py-3 text-[13px] text-[#9a5b00]">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="10" r="8"/><path d="M10 6v5M10 13.5v.01"/></svg>
            <span>Nilai Rp50 juta s.d. Rp200 juta wajib direviu PP. Pilih Pejabat Pengadaan (PP) sebelum mengirim.</span>
        </div>
        @error('id_pp') <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p> @enderror
    </section>

    <!-- Tombol Batal (kembali ke dashboard) dan Kirim; disembunyikan pada status "tinjauan" -->
    @unless ($hanyaBaca)
        <div class="mt-4 flex justify-end gap-3">
            <a href="{{ route('ppbj.dashboard') }}" class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-6 text-[13px] font-semibold text-gray-800 transition hover:bg-gray-50">Batal</a>
            <button type="submit" name="aksi" value="simpan" formnovalidate class="h-10 rounded-lg border border-tosca-900 bg-white px-6 text-[13px] font-semibold text-tosca-900 transition hover:bg-[#eef5f6]">Simpan Draf</button>
            <button type="submit" name="aksi" value="kirim" class="h-10 rounded-lg bg-tosca-900 px-6 text-[13px] font-semibold text-white transition hover:bg-tosca-800">Kirim untuk Review</button>
        </div>
    @endunless

@unless ($hanyaBaca)
</form>
@endunless

@endsection

@push('skrip')
<script>
(() => {
    const metode = document.getElementById('metode_pengadaan');
    const jenis = document.getElementById('jenis_pengadaan');
    if (!metode || !jenis || jenis.tagName !== 'SELECT') return;
    const aturan = JSON.parse(metode.dataset.aturan || '{}');
    const akhir = document.querySelector('[name="anggaran_akhir"]');
    const hitung = () => {
        const angkaAkhir = akhir ? Number((akhir.value || '').replace(/[^0-9]/g, '')) : 0;
        const nilai = angkaAkhir > 0 ? angkaAkhir : Number(metode.dataset.nilai || 0);
        const [batas, atas] = aturan[(jenis.value || '').trim().toLowerCase()] || aturan['barang'];
        metode.value = nilai <= batas ? 'Pengadaan Langsung' : atas;
        perbaruiRouting(nilai);
    };
    const kartu = document.getElementById('routing-pengadaan');
    const pilihPp = document.getElementById('id_pp');
    const label = {Langsung: 'Pengadaan Langsung', PP: 'Direviu PP', PPK: 'Direviu PPK'};
    const info = {
        Langsung: 'Nilai pengadaan di bawah Rp50.000.000: diproses langsung tanpa reviu PP/PPK.',
        PP: 'Nilai pengadaan Rp50.000.000 s.d. Rp200.000.000: paket wajib direviu PP.',
        PPK: 'Nilai pengadaan lebih dari Rp200.000.000: paket wajib direviu PPK.',
    };
    function perbaruiRouting(nilai) {
        if (!kartu) return;
        const r = nilai < 50000000 ? 'Langsung' : (nilai <= 200000000 ? 'PP' : 'PPK');
        kartu.querySelectorAll('[data-baris-routing]').forEach(tr => tr.classList.toggle('bg-[#e3f3f1]', tr.dataset.barisRouting === r));
        document.getElementById('routing_nilai').value = 'Rp ' + nilai.toLocaleString('id-ID');
        document.getElementById('routing_label').value = label[r];
        document.getElementById('routing_info').textContent = info[r];
        if (pilihPp && pilihPp.tagName === 'SELECT') {
            pilihPp.disabled = r !== 'PP';
            if (r !== 'PP') pilihPp.value = '';
            const konflik = r === 'PP' && !pilihPp.value;
            document.getElementById('routing_konflik').classList.toggle('hidden', !konflik);
            document.getElementById('routing_konflik').classList.toggle('flex', konflik);
        }
    }
    pilihPp?.addEventListener('change', hitung);
    jenis.addEventListener('change', hitung);
    akhir?.addEventListener('input', hitung);
    hitung();
})();
</script>
@endpush
