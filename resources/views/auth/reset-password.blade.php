@extends('layouts.auth')

@section('judul', 'Atur Ulang Kata Sandi')

@section('form')
        <div class="w-full max-w-[440px]">
            <div class="mb-8">
                <h2 class="text-[28px] font-extrabold leading-tight text-slate-900">Atur Ulang Kata Sandi</h2>
                <p class="mt-1 text-[15px] text-slate-500">Buat kata sandi baru minimal 8 karakter.</p>
            </div>

            <form data-tanpa-konfirmasi method="POST" action="{{ route('password.update') }}" class="space-y-5">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                @if ($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
                    </div>
                @endif

                <div>
                    <label for="email" class="mb-2 block text-[13px] font-semibold text-slate-900">Alamat Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required readonly
                           class="h-11 w-full rounded-lg border border-slate-200 bg-slate-50 px-4 text-[14px] text-slate-700 outline-none">
                </div>

                @foreach (['password' => 'Kata Sandi Baru', 'password_confirmation' => 'Konfirmasi Kata Sandi Baru'] as $nama => $label)
                    <div>
                        <label for="{{ $nama }}" class="mb-2 block text-[13px] font-semibold text-slate-900">{{ $label }}</label>
                        <div class="relative">
                            <input id="{{ $nama }}" name="{{ $nama }}" type="password" minlength="8" required autocomplete="new-password" placeholder="••••••••"
                                   class="h-11 w-full rounded-lg border border-slate-200 bg-surface px-4 pr-11 text-[14px] text-slate-900 outline-none transition focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/20">
                            <button type="button" data-toggle-sandi="{{ $nama }}" aria-label="Tampilkan kata sandi" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-900 hover:text-slate-600">
                                <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                                <svg class="hidden h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                            </button>
                        </div>
                    </div>
                @endforeach

                <button type="submit" class="!mt-7 h-[46px] w-full rounded-lg bg-brand-800 text-[15px] font-semibold text-white shadow-md shadow-brand-800/20 transition hover:bg-brand-700">
                    Simpan Kata Sandi Baru
                </button>
            </form>

            <a href="{{ route('login') }}" class="mt-6 inline-flex items-center gap-1.5 text-[14px] font-semibold text-brand-800 hover:underline">&larr; Kembali ke halaman masuk</a>
        </div>
@endsection
