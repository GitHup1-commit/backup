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

Schedule::command('pengingat:kirim')->dailyAt('07:00')->withoutOverlapping();

// Kirim email yang menunggu di antrean (notifikasi, dll). Cukup satu cron: * * * * * php artisan schedule:run
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping();

// Uji pengaturan SMTP: php artisan simpatik:uji-email alamat@kampus.ac.id
Artisan::command('simpatik:uji-email {email}', function (string $email) {
    try {
        \Illuminate\Support\Facades\Mail::to($email)->send(new \App\Mail\NotifikasiSimpatik(
            'Uji Pengiriman Email', 'Jika email ini sampai, pengaturan SMTP SIMPATIK-PBJ sudah benar.', config('app.url'), $email
        ));
        $this->info('Email uji dikirim ke ' . $email . ' melalui mailer "' . config('mail.default') . '".');
        if (config('mail.default') === 'log') {
            $this->warn('MAIL_MAILER masih "log": email hanya ditulis ke storage/logs/laravel.log, belum benar-benar terkirim.');
        }
    } catch (\Throwable $e) {
        $this->error('Gagal mengirim: ' . $e->getMessage());

        return 1;
    }
})->purpose('Kirim email uji untuk memeriksa pengaturan SMTP');
