<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AutentikasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_halaman_login_tanpa_sso_dan_helpdesk_tidak_bisa_diklik(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertDontSee('Masuk dengan SSO')
            ->assertSee('Layanan IT Helpdesk')
            ->assertSee(route('password.request'));
    }

    public function test_ingat_saya_menyimpan_cookie_remember(): void
    {
        $res = $this->post(route('login.store'), ['email' => 'uji.userunit@example.test', 'password' => 'UserUnit_Uji2026!', 'remember' => '1']);
        $res->assertRedirect();
        $this->assertAuthenticated();
        $this->assertNotNull(User::where('Email_user', 'uji.userunit@example.test')->value('remember_token'));
        $this->assertTrue(collect($res->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
    }

    public function test_lupa_password_mengirim_tautan_dan_reset_berhasil(): void
    {
        Notification::fake();
        $user = User::where('Email_user', 'uji.keuangan@example.test')->firstOrFail();

        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), ['email' => $user->Email_user])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;
            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->Email_user]))->assertOk();
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->Email_user,
            'password' => 'SandiBaru_2026!', 'password_confirmation' => 'SandiBaru_2026!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('SandiBaru_2026!', $user->fresh()->Password));
        $this->post(route('login.store'), ['email' => $user->Email_user, 'password' => 'SandiBaru_2026!'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_login_dibatasi_lima_kali_gagal_per_menit(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => 'uji.ppbj@example.test', 'password' => 'salah-' . $i])
                ->assertSessionHasErrors('email');
        }
        $this->post(route('login.store'), ['email' => 'uji.ppbj@example.test', 'password' => 'salah-lagi'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', session()->get('errors')->getBag('default')->first('email'));
        $this->assertGuest();
    }

    public function test_halaman_login_tanpa_data_contoh_lama(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertDontSee('PR-2024-089')->assertDontSee('v2.4.0-Beta')->assertDontSee('2024 Universitas')
            ->assertSee('Pengadaan Terbaru')->assertSee('&copy; ' . now()->year, false);
    }
}
