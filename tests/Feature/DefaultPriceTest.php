<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\Outlet;
use App\Models\Period;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DefaultPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_harga_awal_mengikuti_jenis_pelanggan(): void
    {
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        Period::create(['year' => 2026, 'month' => 5, 'label' => 'Mei 2026', 'status' => 'open', 'cost_price' => 16500]);
        Courier::create(['name' => 'Epul']);
        $outlet = Outlet::create(['name' => 'Fahrul']);
        $biasa = Customer::create(['name' => 'Agus']);
        $pangkalan = Customer::create(['name' => 'Mae', 'outlet_id' => $outlet->id]);
        $rumah = Customer::create(['name' => 'Rumah']);

        foreach (['/distributions', '/distributions/create'] as $url) {
            $prices = $this->get($url)->assertOk()->viewData('customerOptions')->pluck('price', 'id');
            $this->assertSame([18500, 18000, 16500], [$prices[$biasa->id], $prices[$pangkalan->id], $prices[$rumah->id]]);
        }
    }
}
