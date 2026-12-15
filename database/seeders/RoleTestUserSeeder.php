<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun pengujian untuk setiap role. Kata sandi setiap akun harus unik (lihat Password_fingerprint).
 * PPK dibuat empat akun karena PPBJ memilih salah satu dari empat PPK saat menugaskan review (FR-17).
 */
class RoleTestUserSeeder extends Seeder
{
    /** Buat atau perbarui akun pengujian untuk setiap role (password dari seeder ini). */
    public function run(): void
    {
        $akunPengujian = [
            ['Pengguna Pengujian', 'uji.userunit@example.test', 'User Unit', 'UserUnit_Uji2026!', 'Jurusan Teknik Informatika dan Komputer'],
            ['Pengujian Wadir 2', 'uji.wadir2@example.test', 'Wadir 2', 'Wadir2_Uji2026!', 'Pimpinan'],
            ['Pengujian Perencanaan', 'uji.perencanaan@example.test', 'Perencanaan', 'Rencana_Uji2026!', 'Unit Perencanaan'],
            ['Pengujian PPBJ', 'uji.ppbj@example.test', 'PPBJ', 'PPBJ_Uji2026!', 'Unit Pengadaan Barang/Jasa'],
            ['Pengujian PP', 'uji.pp@example.test', 'PP', 'PP_Uji2026!', 'Unit Pengadaan Barang/Jasa'],
            ['Pengujian PPK', 'uji.ppk@example.test', 'PPK', 'PPK_Uji2026!', 'Biro Umum dan Keuangan'],
            ['Pengujian PPK 2', 'uji.ppk2@example.test', 'PPK', 'PPK2_Uji2026!', 'Biro Umum dan Keuangan'],
            ['Pengujian PPK 3', 'uji.ppk3@example.test', 'PPK', 'PPK3_Uji2026!', 'Biro Umum dan Keuangan'],
            ['Pengujian PPK 4', 'uji.ppk4@example.test', 'PPK', 'PPK4_Uji2026!', 'Biro Umum dan Keuangan'],
            ['Pengujian Perlengkapan', 'uji.perlengkapan@example.test', 'Perlengkapan', 'Perlengkapan_Uji2026!', 'Unit Perlengkapan'],
            ['Pengujian Keuangan', 'uji.keuangan@example.test', 'Keuangan', 'Keuangan_Uji2026!', 'Biro Umum dan Keuangan'],
            ['Pengujian Super Admin', 'uji.admin@example.test', 'Super Admin', 'Admin_Uji2026!', null],
            // Akun nyata untuk uji coba notifikasi email (role User Unit; role dapat diubah Admin di Manajemen Pengguna)
            ['Mahfudh', 'mahfudhalrafif7@gmail.com', 'User Unit', 'Mahfudh_Uji2026!', 'Jurusan Teknik Informatika dan Komputer'],
        ];

        foreach ($akunPengujian as $i => [$nama, $email, $role, $password, $unit]) {
            $user = User::firstOrNew(['Email_user' => $email]);

            $user->Nama_lengkap = $nama;
            $user->Id_role = Role::where('Nama_role', $role)->value('Id_role');
            $user->Id_unit = $unit ? Unit::where('Nama_unit', $unit)->value('Id_unit') : null;
            $user->Asal_unit = $unit;
            $user->NIP = $user->NIP ?: sprintf('19900101202601%04d', $i + 1);
            $user->Status_user = 'Aktif';

            // Password hanya diatur jika akun baru atau fingerprint akun lama masih kosong.
            if (! $user->exists || empty($user->Password_fingerprint)) {
                $user->setPasswordWithFingerprint($password);
            }

            $user->save();
        }
    }
}
