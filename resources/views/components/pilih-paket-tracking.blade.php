{{--
    Pemilih tracking per paket pengadaan: pilih MAK pada permohonan, lalu paket pengadaan dari MAK tersebut.
    Mengirim GET ?mak=..&paket=.. ke halaman yang sama (atau $aksi), lalu timeline dihitung untuk paket terpilih.
    Props:
      pilihan    : Alur::pilihanPaket($pengajuan)
      makAktif   : id alokasi terpilih (nullable)
      paketAktif : id paket terpilih (nullable)
      aksi       : URL tujuan form (default: halaman saat ini)
      tambahan   : query tambahan yang dipertahankan (mis. ['lacak' => 1])
--}}
@props(['pilihan' => [], 'makAktif' => null, 'paketAktif' => null, 'aksi' => null, 'tambahan' => []])

@php
    $makAktif = $makAktif ?: (collect($pilihan)->first(fn ($m) => collect($m['paket'])->contains('id', (int) $paketAktif))['id'] ?? null);
    $adaPaket = collect($pilihan)->sum(fn ($m) => count($m['paket'])) > 0;
    $kelasPilih = 'h-[40px] w-full appearance-none rounded-lg border border-gray-200 bg-white pl-3 pr-9 text-[13px] text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20 disabled:bg-[#f6f8fa] disabled:text-gray-400';
@endphp

<form method="GET" action="{{ $aksi ?? url()->current() }}" data-pilih-paket class="rounded-xl border border-[#cdeee9] bg-[#f3fbfa] p-4">
    @foreach ($tambahan as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    <p class="text-[13px] font-bold text-tosca-900">Lacak per Paket Pengadaan</p>
    <p class="mt-0.5 text-[12px] text-gray-600">Pilih MAK, lalu paket pengadaan untuk melihat posisi prosesnya.</p>

    @if (! $adaPaket)
        <p class="mt-3 rounded-lg bg-white px-3 py-2 text-[12px] text-gray-500">Belum ada paket pengadaan. Timeline menampilkan tahap permohonan.</p>
    @else
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="relative">
                <label class="mb-1 block text-[11px] font-semibold text-gray-700">1. Mata Anggaran (MAK)</label>
                <select name="mak" data-pilih-mak class="{{ $kelasPilih }}">
                    <option value="">Pilih MAK</option>
                    @foreach ($pilihan as $m)
                        <option value="{{ $m['id'] }}" @selected((int) $makAktif === $m['id'])>{{ $m['mak'] }} ({{ $m['nominal'] }})</option>
                    @endforeach
                </select>
            </div>
            <div class="relative">
                <label class="mb-1 block text-[11px] font-semibold text-gray-700">2. Paket Pengadaan</label>
                <select name="paket" data-pilih-paket-select class="{{ $kelasPilih }}" @disabled(! $makAktif)>
                    <option value="">Pilih paket</option>
                    @foreach ($pilihan as $m)
                        @foreach ($m['paket'] as $p)
                            <option value="{{ $p['id'] }}" data-mak="{{ $m['id'] }}" @selected((int) $paketAktif === $p['id']) @if ((int) $makAktif !== $m['id']) hidden @endif>
                                {{ $p['kode'] }} · {{ $p['jenis'] }} · {{ $p['nilai'] }} — {{ $p['posisi'] }}
                            </option>
                        @endforeach
                    @endforeach
                </select>
            </div>
        </div>
    @endif
</form>

@once
@push('skrip')
<script>
    // Pemilih tracking: ganti MAK -> saring opsi paket; pilih paket -> kirim form (halaman dimuat ulang dengan timeline paket)
    document.querySelectorAll('[data-pilih-paket]').forEach((form) => {
        const mak = form.querySelector('[data-pilih-mak]');
        const paket = form.querySelector('[data-pilih-paket-select]');
        if (!mak || !paket) return;
        mak.addEventListener('change', () => {
            paket.value = '';
            paket.disabled = !mak.value;
            [...paket.options].forEach((o) => { if (o.value) o.hidden = o.dataset.mak !== mak.value; });
            const pilihanPaket = [...paket.options].filter((o) => o.value && !o.hidden);
            if (pilihanPaket.length === 1) { paket.value = pilihanPaket[0].value; form.submit(); }
        });
        paket.addEventListener('change', () => { if (paket.value) form.submit(); });
    });
</script>
@endpush
@endonce
