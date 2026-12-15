<?php

use App\Http\Controllers\Admin\DaftarController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PenggunaController;
use App\Support\Admin\DataAdmin;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\MakController; 
use App\Http\Controllers\Admin\RoleController;  
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\ReferensiController;

/*
 * Rute role Super Admin.
 * Semua URL diawali /admin dan semua nama route diawali "admin." (contoh: admin.dashboard, admin.pengguna.index),
 * sehingga tidak bentrok dengan role lain. Nanti tambahkan middleware role di group ini.
 */
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'role:Super Admin'])
    ->group(function () {

    // Dashboard + Detail (memakai ulang tampilan Detail Tracking milik PPK)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/{id}', [DashboardController::class, 'show'])->whereNumber('id')->name('dashboard.show');
    Route::get('/dashboard/{id}/tahap/{nomor}', [DashboardController::class, 'tahap'])->whereNumber(['id', 'nomor'])->name('dashboard.tahap');

// Halaman daftar Manajemen Pengguna
Route::get('/pengguna', [DaftarController::class, 'index'])
    ->defaults('bagian', 'pengguna')
    ->name('pengguna.index');
    
    // CRUD khusus Manajemen Pengguna
    Route::get('/pengguna/create', [PenggunaController::class, 'create'])
    ->name('pengguna.create');

    Route::post('/pengguna', [PenggunaController::class, 'store'])
    ->name('pengguna.store');

    Route::put('/pengguna/{id}', [PenggunaController::class, 'update'])
    ->whereNumber('id')
    ->name('pengguna.update');

    Route::delete('/pengguna/{id}', [PenggunaController::class, 'destroy'])
    ->whereNumber('id')
    ->name('pengguna.destroy');

    // CRUD khusus Role & Hak Akses
Route::post('/role', [RoleController::class, 'store'])
    ->name('role.store');

Route::put('/role/{id}', [RoleController::class, 'update'])
    ->whereNumber('id')
    ->name('role.update');

Route::delete('/role/{id}', [RoleController::class, 'destroy'])
    ->whereNumber('id')
    ->name('role.destroy');

    // CRUD khusus Mata Anggaran (MAK)
Route::post('/mak', [MakController::class, 'store'])
    ->name('mak.store');

Route::put('/mak/{id}', [MakController::class, 'update'])
    ->whereNumber('id')
    ->name('mak.update');

Route::delete('/mak/{id}', [MakController::class, 'destroy'])
    ->whereNumber('id')
    ->name('mak.destroy');

    // Force cancel pengadaan (FR-07)
    Route::post('/pengajuan/{id}/batalkan', [DashboardController::class, 'batalkan'])->whereNumber('id')->name('pengajuan.batalkan');

    // CRUD master referensi (jenis anggaran, jenis & metode pengadaan)
    Route::post('/referensi', [ReferensiController::class, 'store'])->name('referensi.store');
    Route::put('/referensi/{id}', [ReferensiController::class, 'update'])->whereNumber('id')->name('referensi.update');
    Route::delete('/referensi/{id}', [ReferensiController::class, 'destroy'])->whereNumber('id')->name('referensi.destroy');

    // CRUD khusus Unit / Fakultas
Route::post('/unit', [UnitController::class, 'store'])
    ->name('unit.store');

Route::put('/unit/{id}', [UnitController::class, 'update'])
    ->whereNumber('id')
    ->name('unit.update');

Route::delete('/unit/{id}', [UnitController::class, 'destroy'])
    ->whereNumber('id')
    ->name('unit.destroy');

    // CRUD data transaksi (pengajuan, paket, dokumen, approval, reminder, penerimaan, pembayaran, notifikasi)
    $bagianKelola = implode('|', \App\Support\Admin\KelolaData::BAGIAN);
    Route::post('/kelola/{bagian}', [\App\Http\Controllers\Admin\KelolaDataController::class, 'store'])->where('bagian', $bagianKelola)->name('kelola.store');
    Route::put('/kelola/{bagian}/{id}', [\App\Http\Controllers\Admin\KelolaDataController::class, 'update'])->where('bagian', $bagianKelola)->whereNumber('id')->name('kelola.update');
    Route::delete('/kelola/{bagian}/{id}', [\App\Http\Controllers\Admin\KelolaDataController::class, 'destroy'])->where('bagian', $bagianKelola)->whereNumber('id')->name('kelola.destroy');

    // 13 halaman daftar (MASTER DATA, TRANSAKSI, SISTEM) memakai satu controller dan satu view generik; yang berbeda hanya datanya
    foreach (DataAdmin::BAGIAN as $bagian) {
    // Halaman pengguna akan ditangani secara khusus.
    if ($bagian === 'pengguna') {
        continue;
    }

    Route::get('/'.$bagian, [DaftarController::class, 'index'])
        ->defaults('bagian', $bagian)
        ->name($bagian.'.index');
}
});
