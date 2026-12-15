<?php

return [
    // Versi aplikasi yang ditampilkan di halaman login
    'versi' => env('SIMPATIK_VERSI', '1.0'),

    // Nama instansi untuk halaman login & email
    'instansi' => env('SIMPATIK_INSTANSI', 'Politeknik Negeri Jakarta'),

    // Kirim salinan setiap notifikasi aplikasi ke email penerima (butuh SMTP + antrean berjalan)
    'email_notifikasi' => (bool) env('NOTIFIKASI_EMAIL', false),
];
