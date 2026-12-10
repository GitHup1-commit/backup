@extends('layouts.auth')

@section('judul', 'Lupa Password')

@section('form')
        <div class="w-full max-w-[440px]">
            <div class="mb-8">
                <h2 class="text-[28px] font-extrabold leading-tight text-slate-900">Lupa Password?</h2>
                <p class="mt-1 text-[15px] text-slate-500">Masukkan email akun Anda. Kami akan mengirim tautan untuk mengatur ulang kata sandi.</p>
            </div>

            <form data-tanpa-konfirmasi method="POST" action="{{ route('password.email') }}" class="space-y-5">
                @csrf

                @if (session('status'))
                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
                @endif

                {{-- Mode pengembangan (MAIL_MAILER=log): email tidak benar-benar terkirim, jadi tautan ditampilkan di sini --}}
                @if (session('tautan_reset'))
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        <p class="font-semibold">Mode pengembangan: email tidak dikirim.</p>
                        <a href="{{ session('tautan_reset') }}" class="mt-1 inline-block font-bold text-brand-800 underline">Buka tautan reset kata sandi</a>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
                    </div>
                @endif

                <div>
                    <label for="email" class="mb-2 block text-[13px] font-semibold text-slate-900">Alamat Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="operator@universitas.ac.id" autocomplete="email" required
                           class="h-11 w-full rounded-lg border border-slate-200 bg-surface px-4 text-[14px] text-slate-900 placeholder-slate-500 outline-none transition focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/20">
                </div>

                <button type="submit" class="!mt-7 h-[46px] w-full rounded-lg bg-brand-800 text-[15px] font-semibold text-white shadow-md shadow-brand-800/20 transition hover:bg-brand-700">
                    Kirim Tautan Reset
                </button>
            </form>

            <a href="{{ route('login') }}" class="mt-6 inline-flex items-center gap-1.5 text-[14px] font-semibold text-brand-800 hover:underline">&larr; Kembali ke halaman masuk</a>
        </div>
@endsection
