<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Alur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Lupa kata sandi: kirim tautan reset ke email akun, lalu atur kata sandi baru.
 * Pada mode pengembangan (MAIL_MAILER=log) tautan juga ditampilkan di layar karena email tidak benar-benar terkirim.
 */
class LupaPasswordController extends Controller
{
    /** Halaman formulir lupa kata sandi. */
    public function form()
    {
        return view('auth.lupa-password');
    }

    /** Kirim tautan reset kata sandi ke email bila terdaftar; pesan sama untuk email tidak terdaftar agar tidak membocorkan akun. */
    public function kirim(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $tautan = null;
        $status = Password::broker()->sendResetLink(['Email_user' => $data['email']], function (User $user, string $token) use (&$tautan) {
            $tautan = route('password.reset', ['token' => $token, 'email' => $user->Email_user]);
            $user->sendPasswordResetNotification($token);
        });

        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['email' => 'Tunggu sebentar sebelum meminta tautan reset lagi.'])->onlyInput('email');
        }

        // Pesan sama untuk email terdaftar/tidak agar tidak membocorkan akun yang ada
        $kembali = back()->with('status', 'Jika email terdaftar, tautan untuk mengatur ulang kata sandi telah dikirim. Tautan berlaku 60 menit.');

        if ($tautan && config('mail.default') === 'log' && app()->environment('local')) {
            $kembali->with('tautan_reset', $tautan);
        }

        return $kembali;
    }

    /** Halaman formulir kata sandi baru dari tautan reset di email. */
    public function formReset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    /** Validasi token reset lalu simpan kata sandi baru. */
    public function simpan(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        $status = Password::broker()->reset([
            'Email_user' => $data['email'],
            'password' => $data['password'],
            'password_confirmation' => $request->input('password_confirmation'),
            'token' => $data['token'],
        ], function (User $user, string $password) {
            $user->setPasswordWithFingerprint($password);
            $user->setRememberToken(\Illuminate\Support\Str::random(60));
            $user->save();
            Alur::log('Autentikasi', 'Reset Kata Sandi', "Kata sandi akun {$user->Email_user} diatur ulang melalui Lupa Password.");
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => match ($status) {
                Password::INVALID_TOKEN => 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.',
                default => 'Email tidak ditemukan.',
            }]);
        }

        return redirect()->route('login')->with('status', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
    }
}
