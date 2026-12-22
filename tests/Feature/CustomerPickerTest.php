<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\Period;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        Period::create(['year' => 2026, 'month' => 5, 'label' => 'Mei 2026', 'status' => 'open']);
        Courier::create(['name' => 'Epul']);
    }

    public function test_pelanggan_baru_terdaftar_di_master_dan_langsung_muncul_di_pilihan(): void
    {
        $this->postJson('/distributions/customers', ['name' => ' bu siti '])->assertCreated()
            ->assertJson(['name' => 'Bu Siti', 'price' => 18500]);

        $this->getJson('/distributions/customers')->assertOk()->assertJsonFragment(['name' => 'Bu Siti']);
        $this->get('/master')->assertSee('Bu Siti');
    }

    public function test_nama_yang_sudah_ada_tidak_didaftarkan_dua_kali(): void
    {
        Customer::create(['name' => 'Agus']);
        Customer::create(['name' => 'Lama', 'is_active' => false]);

        $this->postJson('/distributions/customers', ['name' => 'AGUS'])->assertUnprocessable()->assertJsonPath('message', 'Agus sudah terdaftar. Pakai yang sudah ada, atau bedakan namanya.');
        $this->postJson('/distributions/customers', ['name' => 'lama'])->assertUnprocessable()->assertJsonPath('message', 'Lama sudah terdaftar tetapi nonaktif. Aktifkan dulu di Data Master.');
        $this->postJson('/distributions/customers', ['name' => ''])->assertUnprocessable();
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_pelanggan_nonaktif_tidak_bisa_dipilih_untuk_input_baru(): void
    {
        Customer::create(['name' => 'Lama', 'is_active' => false]);

        $this->getJson('/distributions/customers')->assertOk()->assertExactJson([]);
    }

    public function test_tamu_tidak_bisa_mendaftarkan_pelanggan(): void
    {
        auth()->logout();

        $this->postJson('/distributions/customers', ['name' => 'Siti'])->assertUnauthorized();
        $this->assertDatabaseCount('customers', 0);
    }
}
