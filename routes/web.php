<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Halaman utama diarahkan ke login

use Illuminate\Support\Facades\Auth;

// Halaman utama menyesuaikan status login dan role pengguna.
Route::get('/', function () {
    if (!Auth::check()) {
        return redirect()->route('login');
    }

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

    $roleName = Auth::user()->role?->Nama_role;

    if (!isset($dashboardRoutes[$roleName])) {
        abort(403, 'Role akun tidak memiliki dashboard.');
    }

    return redirect()->route($dashboardRoutes[$roleName]);
});

// Autentikasi
Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.store');

    // Lupa kata sandi: minta tautan reset -> atur kata sandi baru
    Route::get('/lupa-password', [\App\Http\Controllers\LupaPasswordController::class, 'form'])->name('password.request');
    Route::post('/lupa-password', [\App\Http\Controllers\LupaPasswordController::class, 'kirim'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\LupaPasswordController::class, 'formReset'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\LupaPasswordController::class, 'simpan'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Rute bersama untuk semua pengguna yang sudah masuk: unduh/lihat berkas dan aksi profil
Route::middleware('auth')->group(function () {
    Route::get('/berkas/{id}/unduh', [\App\Http\Controllers\Bersama\BerkasController::class, 'unduh'])->whereNumber('id')->name('berkas.unduh');
    Route::get('/berkas/{id}/lihat', [\App\Http\Controllers\Bersama\BerkasController::class, 'lihat'])->whereNumber('id')->name('berkas.lihat');
    Route::get('/berkas/tanda-tangan/{id}', [\App\Http\Controllers\Bersama\BerkasController::class, 'tandaTangan'])->whereNumber('id')->name('berkas.tanda-tangan');

    Route::put('/profil', [\App\Http\Controllers\Bersama\ProfilController::class, 'update'])->name('profil.update');
    Route::post('/profil', [\App\Http\Controllers\Bersama\ProfilController::class, 'update']);
    Route::put('/profil/kata-sandi', [\App\Http\Controllers\Bersama\ProfilController::class, 'password'])->name('profil.password');
    Route::post('/profil/preferensi', [\App\Http\Controllers\Bersama\ProfilController::class, 'preferensi'])->name('profil.preferensi');
});

// Rute per role
require __DIR__.'/unit.php';
require __DIR__.'/wadir2.php';
require __DIR__.'/pp.php';
require __DIR__.'/keuangan.php';
require __DIR__.'/ppk.php';
require __DIR__.'/perencanaan.php';
require __DIR__.'/penerimaan.php';
require __DIR__.'/ppbj.php';
require __DIR__.'/admin.php';
