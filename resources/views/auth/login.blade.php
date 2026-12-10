@extends('layouts.auth')

@section('judul', 'Masuk')

@section('form')

        <!-- Kontainer form dengan lebar maksimum sekitar 440px -->
        <div class="w-full max-w-[440px]">

            <!-- Judul sambutan -->
            <div class="mb-8">
                <h2 class="text-[28px] font-extrabold leading-tight text-slate-900">Selamat Datang</h2>
                <p class="mt-1 text-[15px] text-slate-500">Masuk ke akun Anda untuk mengelola pengadaan</p>
            </div>

            <!-- Form login; "Ingat Saya" menyimpan sesi login (cookie remember) sehingga tidak perlu login ulang setelah browser ditutup -->
            <form id="form-login" data-tanpa-konfirmasi method="POST" action="{{ route('login.store') }}" class="space-y-5">
                @csrf

                @if (session('status'))
                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
                @endif

                @if ($errors->any())
                 <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
                @endforeach
                </div>
                @endif

                <!-- Grup input: Alamat Email -->
                <div>
                    <label for="email" class="mb-2 block text-[13px] font-semibold text-slate-900">Alamat Email</label>
                    <div class="relative">
                        <!-- Ikon amplop di sisi kiri input -->
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                        </svg>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="operator@universitas.ac.id" autocomplete="email" required
                               class="h-11 w-full rounded-lg border border-slate-200 bg-surface pl-10 pr-4 text-[14px] text-slate-900 placeholder-slate-500 outline-none transition focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/20">
                    </div>
                </div>

                <!-- Grup input: Kata Sandi (dengan tombol tampil/sembunyi) -->
                <div>
                    <label for="password" class="mb-2 block text-[13px] font-semibold text-slate-900">Kata Sandi</label>
                    <div class="relative">
                        <!-- Ikon gembok di sisi kiri input -->
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                        </svg>
                        <input id="password" name="password" type="password" placeholder="••••••••" autocomplete="current-password" required
                               class="h-11 w-full rounded-lg border border-slate-200 bg-surface pl-10 pr-11 text-[14px] text-slate-900 placeholder-slate-500 outline-none transition focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/20">
                        <!-- Tombol mata untuk menampilkan / menyembunyikan kata sandi -->
                        <button type="button" id="toggle-password" data-toggle-sandi="password" aria-label="Tampilkan kata sandi"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-900 transition hover:text-slate-600">
                            <!-- Ikon mata tercoret (kata sandi tersembunyi) -->
                            <svg id="ikon-mata-tutup" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                            <!-- Ikon mata terbuka (kata sandi terlihat) -->
                            <svg id="ikon-mata-buka" class="hidden h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Baris opsi: checkbox "Ingat Saya" dan tautan "Lupa Password?" -->
                <div class="flex items-center justify-between">
                    <label class="flex cursor-pointer items-center gap-2 text-[14px] text-slate-500">
    <input
        type="checkbox"
        name="remember"
        value="1"
        @checked(old('remember'))
        class="h-[18px] w-[18px] rounded border-slate-300 accent-brand-800"
    >
    Ingat Saya
</label>
                    <a href="{{ route('password.request') }}" class="text-[13px] font-bold text-accent transition hover:text-brand-700">Lupa Password?</a>
                </div>

                <!-- Tombol utama: Masuk ke Dashboard (teal gelap) -->
                <button type="submit"
                        class="!mt-7 h-[46px] w-full rounded-lg bg-brand-800 text-[15px] font-semibold text-white shadow-md shadow-brand-800/20 transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-800 focus:ring-offset-2">
                    Masuk ke Dashboard
                </button>
            </form>

            <!-- Kotak bantuan di bagian bawah form -->
            <div class="mt-8 flex items-center gap-2.5 rounded-lg bg-slate-100/80 px-3 py-2.5 text-[13px] text-slate-500">
                <!-- Ikon tanda tanya -->
                <svg class="h-[18px] w-[18px] shrink-0 text-slate-900" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
                </svg>
                <p>Butuh bantuan akses? Hubungi <span class="font-bold text-brand-800">Layanan IT Helpdesk</span>.</p>
            </div>
        </div>
@endsection
