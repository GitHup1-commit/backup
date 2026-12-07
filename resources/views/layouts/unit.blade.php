@extends('layouts.base')

{{-- Layout role User Unit (desain V.2): sidebar gradien + header halaman. Role lain membuat layout sendiri (mis. layouts/wadir.blade.php) --}}
@section('badan')

@php
    /*
     * Daftar menu sidebar role User Unit.
     * 'kunci' dicocokkan dengan section menu_aktif pada halaman anak untuk menandai menu yang sedang dibuka.
     * 'rute'  diisi nama route; jika route belum dibuat, tautan sementara diarahkan ke "#".
     * 'badge' (opsional) menampilkan lencana merah berisi jumlah, mis. notifikasi belum dibaca.
     * Item berbentuk ['grup' => 'NAMA GRUP'] (tanpa 'kunci') dirender sebagai judul kelompok menu (dipakai layout Super Admin).
     */
    $menuSidebar ??= [
        ['kunci' => 'dashboard',  'label' => 'Dashboard',  'rute' => 'unit.dashboard',
         'ikon'  => 'M3.75 15.75a8.25 8.25 0 1116.5 0M12 15.75l3-4.5'],
        ['kunci' => 'permohonan', 'label' => 'Permohonan', 'rute' => 'unit.permohonan.index',
         'ikon'  => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m3.75 9v6m3-3H9m1.5-12H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z'],
        ['kunci' => 'tracking',   'label' => 'Tracking',   'rute' => 'unit.tracking.index',
         'ikon'  => 'M9 6.75V15m6-6v8.25m.503 3.498l4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 00-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0z'],
        ['kunci' => 'dokumen',    'label' => 'Dokumen',    'rute' => 'unit.dokumen.index',
         'ikon'  => 'M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z'],
        ['kunci' => 'notifikasi', 'label' => 'Notifikasi', 'rute' => 'unit.notifikasi.index', 'badge' => 3,
         'ikon'  => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0'],
        ['kunci' => 'profil',     'label' => 'Profil',     'rute' => 'unit.profil.show',
         'ikon'  => 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z'],
    ];
    $menuAktif = trim($__env->yieldContent('menu_aktif', 'dashboard'));

    /*
     * Variabel berikut bisa ditimpa oleh layout role lain yang memakai layout ini (lihat layouts/wadir2.blade.php):
     * $labelModul (teks di bawah nama aplikasi), $breadcrumb (teks jejak halaman), dan $kelasPilTa (warna pil tahun anggaran).
     */
    $labelModul ??= 'Modul User';
    $breadcrumb ??= 'SIMPATIK-PBJ / User';
    $kelasPilTa ??= 'border-[#aac2c7] bg-[#cad9de] text-brand-800';

    /* Teks pil di samping judul, serta tinggi dan jarak item menu (layout dengan menu panjang bisa memadatkannya) */
    $teksPilTa ??= 'TA ' . now()->year . ' - AKTIF';
    $tinggiMenu ??= 'h-[42px]';
    $jarakMenu ??= 'space-y-[5px]';

    /*
     * Identitas pengguna diambil dari auth()->user(); badge Notifikasi dihitung dari notifikasi belum dibaca.
     */

$penggunaAktif = auth()->user();

$namaPengguna = $penggunaAktif?->Nama_lengkap ?? 'Pengguna';

$kataNama = preg_split('/\s+/', trim($namaPengguna));

$inisialPengguna = collect($kataNama)
    ->filter()
    ->take(2)
    ->map(fn ($kata) => mb_strtoupper(mb_substr($kata, 0, 1)))
    ->implode('');

$penggunaLogin = [
    'nama' => $namaPengguna,
    'inisial' => $inisialPengguna ?: 'U',
    'keterangan' => $penggunaAktif?->Email_user ?? 'Email belum tersedia',
];


    /* Lencana menu Notifikasi = jumlah notifikasi belum dibaca milik pengguna login */
    $jumlahBelumDibaca = $penggunaAktif
        ? \App\Models\Notifikasi::where('Id_user', $penggunaAktif->Id_user)->whereNull('Dibaca_pada')->count()
        : 0;
    $menuSidebar = array_map(function ($menu) use ($jumlahBelumDibaca) {
        if (($menu['kunci'] ?? null) === 'notifikasi') {
            $menu['badge'] = $jumlahBelumDibaca;
        }
        return $menu;
    }, $menuSidebar);

    /* Pop-up pengingat H-2 (FR-21): pengingat belum dibaca yang belum pernah ditampilkan pada sesi ini */
    $pengingatPopup = collect();
    if ($penggunaAktif) {
        $sudahTampil = session('pengingat_tampil', []);
        $pengingatPopup = \App\Models\Notifikasi::where('Id_user', $penggunaAktif->Id_user)
            ->where('Kategori', 'Reminder')
            ->whereNull('Dibaca_pada')
            ->whereNotIn('Id_notifikasi', $sudahTampil ?: [0])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();
        if ($pengingatPopup->isNotEmpty()) {
            session(['pengingat_tampil' => array_merge($sudahTampil, $pengingatPopup->pluck('Id_notifikasi')->all())]);
        }
    }
    $awalanRute = explode('.', (string) (request()->route()?->getName() ?? ''))[0];

    /* Tanggal hari ini mengikuti zona waktu aplikasi (config/app.php) */
    $tanggalHariIni = \Illuminate\Support\Carbon::now()->locale('id')->translatedFormat('l, d M Y');
@endphp

<div class="latar-unit flex min-h-screen">

    <!-- ===================== SIDEBAR NAVIGASI UTAMA (lebar tetap 259px, menempel di sisi kiri layar) ===================== -->
    <aside class="sidebar-unit sticky top-0 flex h-screen w-[259px] shrink-0 flex-col overflow-hidden rounded-r-[22px] text-white">

        <!-- Hiasan garis gelombang tipis di latar sidebar (murni dekorasi) -->
        <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 259 900" preserveAspectRatio="none" fill="none" aria-hidden="true">
            <path d="M0 95 C60 100 180 100 259 80" stroke="white" stroke-opacity="0.12"/>
            <path d="M0 330 C90 300 200 380 259 470 L259 330" stroke="white" stroke-opacity="0.08"/>
            <path d="M0 520 C80 470 180 560 259 640" stroke="white" stroke-opacity="0.10"/>
            <path d="M0 700 C70 640 160 700 259 790" stroke="white" stroke-opacity="0.07"/>
            <path d="M-20 560 C60 600 80 780 140 900" stroke="white" stroke-opacity="0.05"/>
        </svg>

        <!-- Bagian logo: lingkaran ikon centang + nama aplikasi + label modul -->
        <div class="relative flex items-center gap-3 px-[19px] pb-[15px] pt-[31px]">
            <div class="flex h-[46px] w-[46px] shrink-0 items-center justify-center rounded-full bg-tosca-400">
                <svg class="h-6 w-6" fill="none" stroke="white" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5" />
                </svg>
            </div>
            <div>
                <p class="text-[20px] font-bold leading-tight">SIMPATIK-PBJ</p>
                <p class="mt-[3px] text-[12px] font-bold uppercase leading-tight text-[#3fd1c0]">{{ $labelModul }}</p>
            </div>
        </div>

        <!-- Daftar menu navigasi: menu yang sedang dibuka diberi latar tosca terang -->
        <nav class="relative mt-[17px] min-h-0 flex-1 overflow-y-auto pl-[19px] pr-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden {{ $jarakMenu }}">
            @foreach ($menuSidebar as $menu)
                {{-- Judul kelompok menu (mis. MASTER DATA) --}}
                @isset($menu['grup'])
                    <p class="px-1 pb-0.5 pt-3 text-[10px] font-bold uppercase tracking-wide text-white/55">{{ $menu['grup'] }}</p>
                    @continue
                @endisset
                @php $aktif = $menu['kunci'] === $menuAktif; @endphp
                <a href="{{ Route::has($menu['rute']) ? route($menu['rute']) : '#' }}"
                   class="flex {{ $tinggiMenu }} items-center gap-3 rounded-lg px-4 text-[15px] transition
                          {{ $aktif ? 'bg-tosca-600 font-medium text-white' : 'text-white/80 hover:bg-white/5 hover:text-white' }}">
                    <svg class="h-[19px] w-[19px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $menu['ikon'] }}" />
                    </svg>
                    <span class="flex-1">{{ $menu['label'] }}</span>

                    <!-- Lencana merah jumlah item belum dibaca (hanya untuk menu yang punya kunci badge) -->
                    @if (!empty($menu['badge']))
                        <span class="flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-[#ef5350] px-1 text-[10px] font-semibold leading-none text-white">{{ $menu['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>


            <!-- Kartu pengguna di dasar sidebar: avatar inisial, nama, dan NIP -->
            <div class="relative mt-auto pb-5 pl-[15px] pr-[17px]">
                <div class="flex items-center gap-3 rounded-xl border border-white/20 bg-[#126577] px-3 py-[11px]">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-tosca-400 text-[14px] font-bold">
                        {{ $penggunaLogin['inisial'] }}
                    </div>

                    <div class="min-w-0">
                        <p class="truncate text-[13px] font-bold leading-tight">
                            {{ $penggunaLogin['nama'] }}
                        </p>
                        <p class="mt-1 truncate text-[10px] leading-tight text-white/60">
                            {{ $penggunaLogin['keterangan'] ?? 'NIP. '.$penggunaLogin['nip'] }}
                        </p>
                    </div>
                </div>

                <!-- Tombol Logout -->
                <form action="{{ route('logout') }}" method="POST" class="mt-3">
                    @csrf
                    <button
                        type="submit"
                        class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left text-sm font-medium text-white/80 transition hover:bg-red-500/20 hover:text-white"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6A2.25 2.25 0 005.25 5.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M18 15l3-3m0 0l-3-3m3 3H9" />
                        </svg>
                        <span>Logout</span>
                    </button>
                </form>
            </div>
        </aside>


    <!-- ===================== AREA KONTEN UTAMA ===================== -->
    <div class="relative flex min-w-0 flex-1 flex-col px-6 pb-8 pt-6">

        <!-- Hiasan gelombang tipis di pojok kanan atas halaman (murni dekorasi) -->
        <svg class="pointer-events-none absolute right-0 top-0 h-[170px] w-[620px] max-w-full" viewBox="0 0 620 170" fill="none" aria-hidden="true">
            <path d="M0 150 C180 150 300 50 420 40 C500 33 560 20 620 0" stroke="#c9e9ee" stroke-opacity="0.8"/>
            <path d="M120 170 C260 150 380 80 470 70 C540 62 590 45 620 30" stroke="#d7eef2" stroke-opacity="0.8"/>
        </svg>

        {{-- Halaman yang punya header sendiri (mis. Notifikasi) mengisi section header_halaman; selainnya memakai header standar di bawah --}}
        @hasSection('header_halaman')
            @yield('header_halaman')
        @else
        <!-- Header halaman: breadcrumb, (tombol kembali opsional), judul halaman + badge tahun anggaran, dan tanggal hari ini -->
        <header class="relative">
            <p class="text-[13px] text-gray-600">{{ $breadcrumb }}@hasSection('breadcrumb_ekstra') <span class="px-1">/</span> <span class="font-semibold text-brand-800">@yield('breadcrumb_ekstra')</span>@endif</p>

            <div class="mt-[18px] flex items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <!-- Tombol panah kembali: tampil hanya jika halaman anak mengisi section url_kembali -->
                    @hasSection('url_kembali')
                        <a href="@yield('url_kembali')" aria-label="Kembali"
                           class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-900 transition hover:bg-gray-50">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                            </svg>
                        </a>
                    @endif
                    <h1 class="text-[25px] font-bold leading-[34px]">@yield('judul_halaman', 'Dashboard')</h1>
                    <!-- Badge tahun anggaran aktif -->
                    <span class="rounded-md border px-[20px] py-[3px] text-[13px] font-semibold {{ $kelasPilTa }}">{{ $teksPilTa }}</span>
                </div>

                <!-- Kotak tanggal di pojok kanan atas. Sudah dirender dinamis oleh PHP (variabel tanggalHariIni di atas) -->
                <div class="rounded-lg border border-gray-200 bg-white px-[22px] py-[8px] text-[14px] text-gray-800 shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
                    {{ $tanggalHariIni }}
                </div>
            </div>

            {{-- Deskripsi singkat halaman di bawah judul (opsional, diisi section deskripsi_halaman) --}}
            @hasSection('deskripsi_halaman')
                <p class="mt-1 text-[13px] text-gray-600">@yield('deskripsi_halaman')</p>
            @endif
        </header>
        @endif


{{-- NOTIFIKASI SUKSES --}}
@if (session('success'))
    <div class="relative z-20 mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
@endif

{{-- NOTIFIKASI INFO --}}
@if (session('info'))
    <div class="relative z-20 mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
        {{ session('info') }}
    </div>
@endif
{{-- NOTIFIKASI ERROR --}}
@if ($errors->any())
    <div class="relative z-20 mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <ul class="list-inside list-disc space-y-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif


        <!-- Isi halaman: diisi oleh halaman anak melalui section bernama "konten" -->
        <main class="relative mt-[17px] flex-1">
            @yield('konten')
        </main>

        {{-- POP-UP PENGINGAT H-2: tampil sekali per sesi untuk setiap pengingat yang belum dibaca --}}
        @if ($pengingatPopup->isNotEmpty())
            <div id="modal-pengingat" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/30 px-4" role="dialog" aria-modal="true" aria-labelledby="judul-pengingat">
                <div class="w-full max-w-[480px] rounded-2xl border border-gray-100 bg-white p-6 shadow-xl">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#fdf0c8] text-[#e0a41a]">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </span>
                        <h2 id="judul-pengingat" class="text-[17px] font-bold leading-6">Pengingat Tenggat (H-2)</h2>
                    </div>
                    <ul class="mt-4 space-y-3">
                        @foreach ($pengingatPopup as $pengingat)
                            <li class="rounded-lg border border-[#f6e3a9] bg-[#fffaeb] px-4 py-3">
                                <p class="text-[13px] font-bold leading-5">{{ $pengingat->Judul }}</p>
                                <p class="mt-0.5 text-[12.5px] leading-5 text-gray-700">{{ $pengingat->Pesan }}</p>
                                @if ($pengingat->Tautan)
                                    <a href="{{ $pengingat->Tautan }}" class="mt-1 inline-block text-[12px] font-semibold text-tosca-400 hover:underline">Lihat detail</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-5 flex justify-end gap-3">
                        @if (Route::has($awalanRute . '.notifikasi.index'))
                            <a href="{{ route($awalanRute . '.notifikasi.index', ['tab' => 'reminder']) }}" class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-5 text-[13px] font-semibold text-gray-700 transition hover:bg-gray-50">Semua Pengingat</a>
                        @endif
                        <button type="button" onclick="document.getElementById('modal-pengingat').remove()" class="h-10 rounded-lg bg-tosca-900 px-5 text-[13px] font-semibold text-white transition hover:bg-tosca-800">Mengerti</button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>

@endsection
