<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Isi data awal: role, master data, akun pengujian, dan (khusus APP_ENV=local) data demo. */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            MasterDataSeeder::class,
            RoleTestUserSeeder::class,
        ]);

        // Data contoh di setiap tahap alur hanya untuk lingkungan lokal (bukan pengujian otomatis / produksi)
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
