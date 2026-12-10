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
    /*
     * Data langkah timeline "Status Pengadaan Terkini".
     * state: 'completed' = selesai (titik hijau + ikon centang),
     *        'active'    = sedang berjalan (titik oranye + kartu disorot),
     *        'pending'   = belum dimulai (titik abu-abu)
     */
    $langkahTimeline = [
        ['judul' => 'Pengajuan Usulan Barang/Jasa',         'waktu' => '14 Okt 2024 - 09:30 WIB', 'state' => 'completed'],
        ['judul' => 'Review & Verifikasi Anggaran',         'waktu' => '15 Okt 2024 - 14:15 WIB', 'state' => 'completed'],
        ['judul' => 'Persetujuan Pejabat Pembuat Komitmen', 'waktu' => '16 Okt 2024 - 10:00 WIB', 'state' => 'active'],
        ['judul' => 'Proses Pemilihan Penyedia',            'waktu' => 'Estimasi: 18 Okt 2024',   'state' => 'pending'],
    ];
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

        <!-- Widget kaca: "Status Pengadaan Terkini" -->
        <section class="rounded-[20px] border border-white/10 bg-white/[0.06] p-6">

            <!-- Header widget: titik hijau + judul + kode permohonan, dipisahkan garis tipis di bawahnya -->
            <div class="mb-4 flex items-center justify-between border-b border-white/10 pb-4">
                <div class="flex items-center gap-2.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-accent"></span>
                    <h2 class="text-[15px] font-semibold">Status Pengadaan Terkini</h2>
                </div>
                <span class="rounded-md bg-[#24646e] px-2 py-1 text-[11px] font-semibold tracking-wide text-[#d1f2ed]">PR-2024-089</span>
            </div>

            <!-- Daftar langkah: tiap langkah berupa kartu terpisah, dirender lewat perulangan -->
            <ol class="space-y-2">
                @foreach ($langkahTimeline as $langkah)
                    @php
                        $selesai = $langkah['state'] === 'completed';
                        $aktif   = $langkah['state'] === 'active';
                    @endphp

                    <!-- Kartu langkah; langkah aktif memakai latar lebih terang dan border tipis -->
                    <li class="flex items-center gap-3 rounded-[10px] border px-3.5 py-3
                        {{ $aktif ? 'border-white/25 bg-white/[0.18]' : 'border-transparent bg-white/10' }}">

                        <!-- Titik penanda: hijau (selesai), oranye (aktif), abu-abu (menunggu) -->
                        <span class="h-2 w-2 shrink-0 rounded-full
                            {{ $selesai ? 'bg-accent' : ($aktif ? 'bg-amber-500' : 'bg-[#58828d]') }}"></span>

                        <!-- Judul langkah dan keterangan waktu -->
                        <div class="min-w-0 flex-1">
                            <p class="text-[13px] font-semibold leading-snug">{{ $langkah['judul'] }}</p>
                            <p class="text-[12px] leading-snug text-white/65">{{ $langkah['waktu'] }}</p>
                        </div>

                        <!-- Ikon di sisi kanan: centang untuk langkah selesai, jam untuk lainnya -->
                        @if ($selesai)
                            <svg class="h-[18px] w-[18px] shrink-0 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        @else
                            <svg class="h-[18px] w-[18px] shrink-0 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>

        <!-- Footer panel kiri: hak cipta dan versi aplikasi -->
        <footer class="flex items-center justify-between text-[13px] text-white/50">
            <span>&copy; 2024 Universitas Procurement System</span>
            <span>v2.4.0-Beta</span>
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
