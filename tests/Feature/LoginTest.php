<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $password, string $username = 'epul')
    {
        return $this->from('/login')->post('/login', ['username' => $username, 'password' => $password]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['epul', 'admin'] as $name) {
            User::create(['name' => $name, 'username' => $name, 'email' => "$name@example.com", 'password' => 'rahasia']);
        }
    }

    public function test_diblokir_setelah_lima_kali_gagal_lalu_bisa_lagi_semenit_kemudian(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login('salah')->assertSessionHasErrors(['username' => 'Username atau password salah.']);
        }

        $this->login('rahasia')->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->login('rahasia')->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_blokir_tidak_mengenai_username_lain(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login('salah');
        }

        $this->login('rahasia', 'admin');
        $this->assertAuthenticated();
    }

    public function test_login_berhasil_mengulang_hitungan_gagal(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->login('salah');
        }
        $this->login('rahasia');
        $this->post('/logout');

        $this->login('salah')->assertSessionHasErrors(['username' => 'Username atau password salah.']);
        $this->login('rahasia');
        $this->assertAuthenticated();
    }
}
