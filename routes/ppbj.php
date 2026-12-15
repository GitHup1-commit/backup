<?php

use App\Http\Controllers\Ppbj\DashboardController;
use App\Http\Controllers\Ppbj\KontrakController;
use App\Http\Controllers\Ppbj\NotifikasiController;
use App\Http\Controllers\Ppbj\PembayaranController;
use App\Http\Controllers\Ppbj\PengadaanController;
use App\Http\Controllers\Ppbj\ProfilController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Ppbj\PaketPengadaanController;

/*
 * Rute role PPBJ.
 * Semua URL diawali /ppbj dan semua nama route diawali "ppbj." (contoh: ppbj.dashboard),
 * sehingga tidak bentrok dengan role lain. Nanti tambahkan middleware role di group ini.
 */
Route::prefix('ppbj')
    ->name('ppbj.')
    ->middleware(['auth', 'role:PPBJ'])
    ->group(function () {

    // Dashboard PPBJ: 4 kartu ringkasan + Daftar Permohonan (jenis pengadaan dan PIC)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Metode Pengadaan (satu halaman, tampilan menyesuaikan status: diproses/selesai = form, revisi = + Permintaan Perbaikan, tinjauan = hanya-baca)
    Route::get('/pengadaan', [PengadaanController::class, 'index'])->name('pengadaan.index');
    Route::get('/pengadaan/{id}', [PengadaanController::class, 'show'])->whereNumber('id')->name('pengadaan.show');

    // Simpan pencatatan metode dan informasi pengadaan PPBJ.
    Route::post('/pengadaan/{id}', [PengadaanController::class, 'update'])->whereNumber('id')->name('pengadaan.update');

    // Pembentukan paket pengadaan berdasarkan alokasi MAK.
    Route::get('/paket', [PaketPengadaanController::class, 'index'])->name('paket.index');
    Route::post('/paket', [PaketPengadaanController::class, 'store'])->name('paket.store');
    Route::get('/paket/alokasi/{id}', [PaketPengadaanController::class, 'split'])->whereNumber('id')->name('paket.split');
    Route::post('/paket/alokasi/{id}', [PaketPengadaanController::class, 'simpanSplit'])->whereNumber('id')->name('paket.split.simpan');
    Route::delete('/paket/{id}', [PaketPengadaanController::class, 'destroy'])->whereNumber('id')->name('paket.destroy');
    Route::post('/paket/alokasi/{id}/tidak-dipakai', [PaketPengadaanController::class, 'tandaiTidakDipakai'])->whereNumber('id')->name('paket.tidak-dipakai');

    // Lihat Permohonan: memakai ulang tampilan Detail Permohonan (komponen ppk.tracking.tahap.memo) dengan layout PPBJ
    Route::get('/pengadaan/{id}/permohonan', [PengadaanController::class, 'permohonan'])->whereNumber('id')->name('permohonan.show');

    // Kontrak & SPK: dashboard + Detail Kontrak + form Unggah / Edit Kontrak & SPK + Dokumentasi Penerimaan (hanya-baca)
    Route::get('/kontrak', [KontrakController::class, 'index'])->name('kontrak.index');
    Route::get('/kontrak/{id}', [KontrakController::class, 'show'])->whereNumber('id')->name('kontrak.show');
    Route::get('/kontrak/{id}/unggah', [KontrakController::class, 'edit'])->whereNumber('id')->name('kontrak.edit');
    Route::post('/kontrak/{id}/unggah', [KontrakController::class, 'update'])->whereNumber('id')->name('kontrak.update');
    Route::get('/kontrak/{id}/penerimaan', [KontrakController::class, 'penerimaan'])->whereNumber('id')->name('kontrak.penerimaan');

    // Pembayaran: dashboard + satu halaman detail yang berganti tampilan menurut status (unggah, persetujuan paket, selesai)
    Route::get('/pembayaran', [PembayaranController::class, 'index'])->name('pembayaran.index');
    Route::get('/pembayaran/{id}', [PembayaranController::class, 'show'])->whereNumber('id')->name('pembayaran.show');
    Route::post('/pembayaran/{id}/kirim', [PembayaranController::class, 'kirim'])->whereNumber('id')->name('pembayaran.kirim');
    Route::post('/pembayaran/{id}/terbitkan', [PembayaranController::class, 'terbitkan'])->whereNumber('id')->name('pembayaran.terbitkan');

    // Notifikasi (komponen x-notifikasi-panel dipakai bersama role lain) + aksi tandai dibaca
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/dibaca-semua', [NotifikasiController::class, 'tandaiSemuaDibaca'])->name('notifikasi.dibaca-semua');
    Route::post('/notifikasi/{id}/dibaca', [NotifikasiController::class, 'tandaiDibaca'])->whereNumber('id')->name('notifikasi.dibaca');

    // Profil (komponen x-profil-panel dan x-profil-modal dipakai bersama role lain)
    Route::get('/profil', [ProfilController::class, 'show'])->name('profil.show');
});
