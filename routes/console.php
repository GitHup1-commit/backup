<?php

use App\Support\Pengingat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat H-2 (FR-21): kirim notifikasi tenggat pengiriman barang dan jatuh tempo termin pembayaran.
Artisan::command('pengingat:kirim', function () {
    $jumlah = Pengingat::proses();
    $this->info("{$jumlah} pengingat H-2 dikirim.");
})->purpose('Kirim notifikasi pengingat H-2 untuk pengiriman barang dan termin pembayaran');

Schedule::command('pengingat:kirim')->dailyAt('07:00');
