# Tracking Application Pengadaan Barang dan Jasa (PBJ)

Project Laravel untuk tugas PBL Kelompok — Sistem Tracking Pengadaan Barang dan Jasa.

---

## Persyaratan Sistem

- PHP >= 8.2
- Composer >= 2.x
- Node.js >= 18.x (untuk asset frontend)

---

## Cara Instalasi

### 1. Clone repository

`ash
git clone <url-repository>
cd pbj-tracking
`

### 2. Install dependency PHP

`ash
composer install
`

### 3. Install dependency JavaScript (opsional, jika menggunakan asset frontend)

`ash
npm install
`

---

## Konfigurasi

### 4. Salin file .env

`ash
cp .env.example .env
`

> Di Windows (Command Prompt):
> `cmd
> copy .env.example .env
> `

### 5. Generate application key

`ash
php artisan key:generate
`

### 6. Atur konfigurasi database

Buka file .env dan sesuaikan konfigurasi database:

`env
DB_CONNECTION=sqlite
`

> SQLite sudah dikonfigurasi secara default. Tidak diperlukan setup tambahan untuk development.

### 7. Jalankan migrasi database

`ash
php artisan migrate
`

---

## Menjalankan Server Development

`ash
php artisan serve
`

Aplikasi akan berjalan di: **http://localhost:8000**

---

## Perintah Berguna

| Perintah | Keterangan |
|----------|------------|
| php artisan serve | Jalankan server development |
| php artisan migrate | Jalankan migrasi database |
| php artisan migrate:fresh | Reset dan jalankan ulang semua migrasi |
| php artisan make:model NamaModel | Buat model baru |
| php artisan make:controller NamaController | Buat controller baru |
| php artisan make:migration nama_migrasi | Buat file migrasi baru |
| php artisan route:list | Tampilkan semua route yang terdaftar |
| php artisan tinker | Buka Laravel REPL |

---

## Struktur Folder Utama

`
pbj-tracking/
├── app/
│   ├── Http/
│   │   └── Controllers/    # Controller aplikasi
│   ├── Models/             # Model Eloquent
│   └── Providers/          # Service provider
├── bootstrap/              # Bootstrap aplikasi
├── config/                 # Konfigurasi aplikasi
├── database/
│   ├── factories/          # Factory untuk testing
│   ├── migrations/         # File migrasi database
│   └── seeders/            # Seeder database
├── public/                 # Entry point & asset publik
├── resources/
│   ├── css/                # File CSS
│   ├── js/                 # File JavaScript
│   └── views/              # Template Blade
├── routes/
│   └── web.php             # Definisi route web
├── storage/                # File log & cache
├── tests/                  # Unit & Feature test
├── .env.example            # Contoh konfigurasi environment
├── artisan                 # CLI Laravel
├── composer.json           # Dependency PHP
└── package.json            # Dependency JavaScript
`

---

## URL Website

|Page |	URL	| Route name| 
|----------|------------|------------|
|Dashboard | /unit/dashboard | unit.dashboard |
|Daftar Permohonan | /unit/permohonan |unit.permohonan.index |
|Buat Permohonan |	/unit/permohonan/buat | unit.permohonan.create |
|Detail Permohonan | /unit/permohonan/{id} |unit.permohonan.show |
|Tracking |	/unit/tracking/{id?} | unit.tracking.index |
|Dokumen | /unit/dokumen | unit.dokumen.index |

## Akun Pengujian (hasil seeder)

| Role | Email | Password |
|------|-------|----------|
| User Unit | uji.userunit@example.test | UserUnit_Uji2026! |
| Wadir 2 | uji.wadir2@example.test | Wadir2_Uji2026! |
| Perencanaan | uji.perencanaan@example.test | Rencana_Uji2026! |
| PPBJ | uji.ppbj@example.test | PPBJ_Uji2026! |
| PP | uji.pp@example.test | PP_Uji2026! |
| PPK (4 akun) | uji.ppk@example.test, uji.ppk2/3/4@example.test | PPK_Uji2026!, PPK2_Uji2026!, PPK3_Uji2026!, PPK4_Uji2026! |
| Perlengkapan | uji.perlengkapan@example.test | Perlengkapan_Uji2026! |
| Keuangan | uji.keuangan@example.test | Keuangan_Uji2026! |
| Super Admin | uji.admin@example.test | Admin_Uji2026! |

## Alur Sistem

1. **User Unit** mengajukan surat permohonan + RAB/KAK/Spesifikasi (FR-09) dan memantau di menu Tracking (FR-10).
2. **Wadir 2 & PPK** menyetujui paralel; revisi/tolak wajib beralasan (FR-11, FR-12).
3. **Perencanaan** menetapkan dan membagi (split) MAK, lalu menekan *Keputusan* (FR-13, FR-14).
4. **Wadir 2 & PPK** menerbitkan memo di menu *Permohonan MAK*; bila keduanya lengkap permohonan otomatis diteruskan ke PPBJ (FR-15).
5. **PPBJ** membentuk paket per jenis pengadaan di menu *Paket Pengadaan* (FR-16), mengisi metode, vendor, dokumen resmi, dan menugaskan PPK (+PP opsional) (FR-17).
6. **PP → PPK** mereviu; PPK dapat mengembalikan untuk perbaikan atau mengonfirmasi/TTD (FR-18).
7. **PPBJ** mengunggah kontrak/SPK, target pengiriman, dan jadwal termin (FR-19, FR-20). Pengingat H-2 dikirim ke PPBJ, PPK, dan Keuangan (FR-21).
8. **Perlengkapan** memverifikasi barang, mengunggah foto, dokumen serah terima, dan tanda tangan digital (FR-22–FR-24).
9. **PPBJ** mengirim dokumen pembayaran; **Wadir 2 & PPK** menyetujui paralel (FR-25); PPBJ melengkapi dokumen legal vendor (FR-26) dan menerbitkan perintah bayar (PDF otomatis) (FR-27).
10. **Keuangan** memverifikasi dan mengunggah bukti transfer per termin (FR-28, FR-29). Paket/pengajuan otomatis selesai.

Super Admin mengelola pengguna, role, unit, MAK, referensi (jenis anggaran, jenis & metode pengadaan) (FR-04, FR-05),
memantau audit log yang diperbarui otomatis (FR-06), dan dapat membatalkan pengadaan kapan pun dengan notifikasi ke pemohon/PPBJ (FR-07, FR-08).
Dashboard Wadir 2, Perencanaan, PPBJ, Keuangan (dan role lain) memiliki filter bulan, unit, dan status (FR-30).

## Pengujian

Pengujian memakai database PostgreSQL terpisah `simpatik_pbj_test` (lihat `phpunit.xml`):

`ash
createdb simpatik_pbj_test
php artisan test
`

`tests/Feature/AlurPengadaanTest.php` menjalankan alur lengkap dari pengajuan sampai pembayaran dua termin, dan membuka
seluruh halaman setiap role pada setiap tahap.

## Kontribusi (untuk Anggota Kelompok)

1. Selalu buat branch baru sebelum mengerjakan fitur: git checkout -b fitur/nama-fitur
2. Jangan commit file .env (sudah ada di .gitignore)
3. Selalu jalankan composer install setelah pull dari repository
4. Pastikan php artisan migrate dijalankan setelah ada migrasi baru

---

## Lisensi

Project ini dibuat untuk keperluan tugas PBL dan tidak untuk dipublikasikan secara komersial.
"# backup" 
