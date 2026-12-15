<?php

namespace Tests\Feature;

use App\Models\PengajuanSurat;
use App\Models\User;
use App\Support\Alur;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrackingTahapTest extends TestCase
{
    use RefreshDatabase;

    /** Setiap tahap Alur Perjalanan dapat dibuka oleh Admin dan PPK, dan isinya sesuai judul tahap */
    public function test_setiap_tahap_tracking_membuka_detail_yang_sesuai(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $selesai = PengajuanSurat::where('Status_surat', Alur::SELESAI)->firstOrFail();

        $harapan = [
            1 => 'Unit Pengusul',
            2 => 'Wadir 2',
            3 => 'Mata Anggaran (MAK) Ditetapkan',
            4 => 'Keputusan Persetujuan',
            5 => 'Penyusunan Paket oleh PPBJ',
            6 => 'Jalur Reviu',
            7 => 'Informasi Kontrak',
            8 => 'Diterima oleh',
            9 => 'Dokumen Paket Pembayaran',
            10 => 'Pembayaran',
        ];

        foreach ([['uji.admin@example.test', 'admin.dashboard.tahap'], ['uji.ppk@example.test', 'ppk.tracking.tahap']] as [$email, $rute]) {
            $akun = User::where('Email_user', $email)->firstOrFail();
            foreach ($harapan as $nomor => $teks) {
                $this->actingAs($akun)->get(route($rute, [$selesai->Id_pengajuan, $nomor]))->assertOk()->assertSee($teks);
            }
        }

        // Tahap 4 memo, tahap 5 PPBJ (bukan memo lagi); tahap 8 hanya-baca tanpa pesan "berhasil dicatat"; admin tidak melihat "Status Anda"
        $admin = User::where('Email_user', 'uji.admin@example.test')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.dashboard.tahap', [$selesai->Id_pengajuan, 5]))->assertDontSee('Keputusan Persetujuan');
        $this->actingAs($admin)->get(route('admin.dashboard.tahap', [$selesai->Id_pengajuan, 8]))->assertDontSee('berhasil dicatat');
        $this->actingAs($admin)->get(route('admin.dashboard.tahap', [$selesai->Id_pengajuan, 9]))->assertDontSee('>Status Anda<', false);

        // Baris tabel tracking dapat diklik menuju detail
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('data-tautan="' . url('/admin/dashboard') . '/', false);
        $ppk = User::where('Email_user', 'uji.ppk@example.test')->firstOrFail();
        $this->actingAs($ppk)->get(route('ppk.tracking.index'))->assertSee('data-tautan="' . url('/ppk/tracking') . '/', false);
    }

    /** Akun uji coba notifikasi email tersedia dan aktif */
    public function test_akun_mahfudh_untuk_uji_email_tersedia(): void
    {
        $this->seed(DatabaseSeeder::class);
        $u = User::where('Email_user', 'mahfudhalrafif7@gmail.com')->firstOrFail();
        $this->assertSame('Mahfudh', $u->Nama_lengkap);
        $this->assertSame('User Unit', $u->namaRole());
        $this->post(route('login.store'), ['email' => 'mahfudhalrafif7@gmail.com', 'password' => 'Mahfudh_Uji2026!'])->assertRedirect(route('unit.dashboard'));
    }
}
