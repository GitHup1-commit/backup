<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Masuk') - SIMPATIK-PBJ</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased">

@php
    // 5 pengadaan terakhir (bukan draf) beserta posisi prosesnya saat ini; nilai anggaran tidak ditampilkan karena halaman ini publik
    try {
        $pengadaanTerakhir = \App\Models\PengajuanSurat::with('pengadaan')
            ->where('Status_surat', '<>', \App\Support\Alur::DRAFT)
            ->orderByDesc('Id_pengajuan')->limit(5)->get()
            ->map(fn ($p) => [
                'judul' => $p->Judul_surat,
                'no_surat' => $p->No_surat,
                'unit' => $p->Asal_surat,
                'tanggal' => \App\Support\Format::tanggal($p->Tanggal_surat, 'd M Y'),
                'pil' => \App\Support\LabelStatus::pengajuan($p, 'unit'),
            ]);
    } catch (\Throwable $e) {
        $pengadaanTerakhir = collect();
    }
@endphp

<!-- Wrapper utama: layout terbagi dua (split-screen). Di layar kecil, panel kiri disembunyikan -->
<div class="flex min-h-screen">

    <!-- ===================== PANEL KIRI (45%): branding + widget tracking ===================== -->
    <aside class="relative hidden w-[45%] flex-col justify-between overflow-hidden bg-brand-800 px-12 py-12 text-white lg:flex"
           style="background-image: radial-gradient(ellipse 70% 45% at 20% 0%, #136170 0%, rgba(15,75,91,0) 100%);">

        <!-- Bagian atas: badge nama aplikasi, judul, dan deskripsi -->
        <div>
            <!-- Badge "SIMPATIK-PBJ" dengan ikon kubus -->
            <div class="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10             px-3.5 py-2 text-[16px] font-bold">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                </svg>
                SIMPATIK-PBJ
            </div>

            <!-- Judul utama -->
            <h1 class="mt-7 text-[32px] font-bold leading-[1.25]">
                Sistem Informasi Manajemen &amp; Pengawasan Tracking Pengadaan Barang &amp; Jasa
            </h1>

            <!-- Deskripsi singkat -->
            <p class="mt-4 max-w-[520px] text-[14px] leading-[1.65] text-white/70">
                Solusi digital terintegrasi untuk efisiensi, akuntabilitas, dan transparansi proses pengadaan di lingkungan universitas.
            </p>
        </div>

        <!-- Widget kaca: 5 pengadaan terakhir dan posisi prosesnya -->
        <section class="rounded-[20px] border border-white/10 bg-white/[0.06] p-6">
            <div class="mb-4 flex items-center justify-between border-b border-white/10 pb-4">
                <div class="flex items-center gap-2.5">
                    <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-accent"></span>
                    <h2 class="text-[15px] font-semibold">Pengadaan Terbaru</h2>
                </div>
                <span class="rounded-md bg-[#24646e] px-2 py-1 text-[11px] font-semibold tracking-wide text-[#d1f2ed]">LIVE</span>
            </div>

            @if ($pengadaanTerakhir->isEmpty())
                <p class="rounded-[10px] bg-white/10 px-4 py-6 text-center text-[13px] text-white/70">Belum ada pengadaan yang diajukan.</p>
            @else
                <ol class="space-y-2">
                    @foreach ($pengadaanTerakhir as $item)
                        <li class="flex items-center gap-3 rounded-[10px] bg-white/10 px-3.5 py-2.5">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[13px] font-semibold leading-snug" title="{{ $item['judul'] }}">{{ $item['judul'] }}</p>
                                <p class="truncate text-[11.5px] leading-snug text-white/60">{{ $item['no_surat'] }} · {{ $item['tanggal'] }}</p>
                            </div>
                            <span class="shrink-0 whitespace-nowrap rounded-md px-2 py-1 text-[10.5px] font-bold {{ $item['pil'][1] }}">{{ $item['pil'][0] }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
            <p class="mt-4 text-[12px] leading-snug text-white/55">Posisi proses diperbarui otomatis setiap ada perubahan status.</p>
        </section>

        <!-- Footer panel kiri: hak cipta dan versi aplikasi -->
        <footer class="flex items-center justify-between text-[13px] text-white/50">
            <span>&copy; {{ now()->year }} {{ config('simpatik.instansi') }}</span>
            <span>SIMPATIK-PBJ v{{ config('simpatik.versi') }}</span>
        </footer>
    </aside>

    <!-- ===================== PANEL KANAN (55%): form login ===================== -->
    <main class="flex flex-1 items-center justify-center bg-white px-6 py-12">
        @yield('form')
    </main>
</div>

<script>
    // Tampil/sembunyi kata sandi untuk setiap tombol mata di halaman (login & reset)
    document.querySelectorAll('[data-toggle-sandi]').forEach((tombol) => {
        const input = document.getElementById(tombol.dataset.toggleSandi);
        const [ikonTutup, ikonBuka] = tombol.querySelectorAll('svg');
        tombol.addEventListener('click', () => {
            const tersembunyi = input.type === 'password';
            input.type = tersembunyi ? 'text' : 'password';
            ikonTutup.classList.toggle('hidden', tersembunyi);
            ikonBuka.classList.toggle('hidden', !tersembunyi);
            tombol.setAttribute('aria-label', tersembunyi ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        });
    });
</script>
</body>
</html>
