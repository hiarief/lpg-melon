<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuplicateCustomerNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_master_menolak_nama_customer_yang_sama(): void
    {
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        $haji = Customer::create(['name' => 'Pak Haji']);
        $budi = Customer::create(['name' => 'Budi']);

        $this->post('/master/customers', ['name' => 'pak  haji', 'type' => 'regular'])->assertSessionHasErrors('name');
        $this->put("/master/customers/{$budi->id}", ['name' => 'PAK HAJI', 'type' => 'regular', 'is_active' => 1])->assertSessionHasErrors('name');
        $this->assertSame(['Pak Haji', 'Budi'], Customer::orderBy('id')->pluck('name')->all());

        // Menyimpan customer itu sendiri tanpa ganti nama tetap bisa, begitu juga nama yang dibedakan
        $this->put("/master/customers/{$haji->id}", ['name' => 'Pak Haji', 'type' => 'contract', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('contract', $haji->fresh()->type);
        $this->post('/master/customers', ['name' => 'Pak Haji Blok B', 'type' => 'regular'])->assertSessionHasNoErrors();
        $this->assertSame(3, Customer::count());

        $haji->update(['is_active' => false]);
        $this->post('/master/customers', ['name' => 'Pak Haji', 'type' => 'regular'])->assertSessionHasErrors('name');
    }
}
