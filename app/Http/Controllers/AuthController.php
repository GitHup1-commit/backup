<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Memproses login pengguna.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $loginData = [
            'Email_user' => $credentials['email'],
            'password' => $credentials['password'],
        ];

        // Batasi percobaan login: maksimal 5 kali gagal per menit untuk kombinasi email + alamat IP
        $kunciBatas = 'login:' . \Illuminate\Support\Str::lower($credentials['email']) . '|' . $request->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($kunciBatas, 5)) {
            $detik = \Illuminate\Support\Facades\RateLimiter::availableIn($kunciBatas);

            return back()
                ->withErrors(['email' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$detik} detik."])
                ->onlyInput('email');
        }

        if (!Auth::attempt($loginData, $request->boolean('remember'))) {
            \Illuminate\Support\Facades\RateLimiter::hit($kunciBatas, 60);

            return back()
                ->withErrors([
                    'email' => 'Email atau password yang Anda masukkan salah.',
                ])
                ->onlyInput('email');
        }

        \Illuminate\Support\Facades\RateLimiter::clear($kunciBatas);

        $user = Auth::user();

        // Akun nonaktif tidak boleh masuk.
        if (($user->Status_user ?? 'Aktif') !== 'Aktif') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        $user->forceFill(['Terakhir_login' => now()])->save();
        \App\Support\Alur::log('Autentikasi', 'Login', 'Masuk ke sistem.');
        $roleName = $user->role?->Nama_role;

        // Tujuan dashboard berdasarkan role pengguna.
        $dashboardRoutes = [
            'User Unit'    => 'unit.dashboard',
            'Wadir 2'      => 'wadir2.dashboard',
            'Perencanaan'  => 'perencanaan.dashboard',
            'PPBJ'         => 'ppbj.dashboard',
            'PP'           => 'pp.dashboard',
            'PPK'          => 'ppk.dashboard',
            'Perlengkapan' => 'penerimaan.dashboard',
            'Keuangan'     => 'keuangan.dashboard',
            'Super Admin'  => 'admin.dashboard',
        ];

        if (!isset($dashboardRoutes[$roleName])) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'Role akun Anda belum memiliki dashboard yang tersedia.',
                ]);
        }

        return redirect()->route($dashboardRoutes[$roleName]);
    }

    /**
     * Memproses logout pengguna.
     */
    public function logout(Request $request)
    {
        if (Auth::check()) {
            \App\Support\Alur::log('Autentikasi', 'Logout', 'Keluar dari sistem.');
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
