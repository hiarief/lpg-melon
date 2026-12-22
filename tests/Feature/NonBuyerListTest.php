<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\Distribution;
use App\Models\Period;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NonBuyerListTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_tanpa_transaksi_dipisah_dari_rekap(): void
    {
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        $april = Period::create(['year' => 2026, 'month' => 4, 'label' => 'April 2026', 'status' => 'closed', 'cost_price' => 16000]);
        $mei = Period::create(['year' => 2026, 'month' => 5, 'label' => 'Mei 2026', 'status' => 'open', 'cost_price' => 16000]);
        $courier = Courier::create(['name' => 'Epul']);
        [$agus, $budi, $citra] = array_map(fn ($n) => Customer::create(['name' => $n]), ['Agus', 'Budi', 'Citra']);
        Customer::create(['name' => 'Dedi', 'is_active' => false]);

        foreach ([[$mei, $agus, '2026-05-03'], [$april, $budi, '2026-04-10'], [$april, $budi, '2026-04-20']] as [$period, $customer, $date]) {
            Distribution::create([
                'period_id' => $period->id, 'customer_id' => $customer->id, 'courier_id' => $courier->id,
                'dist_date' => $date, 'qty' => 2, 'price_per_unit' => 18500, 'paid_amount' => 37000, 'payment_status' => 'paid',
            ]);
        }

        $page = $this->get('/distributions')->assertOk()->assertSee('20/04/2026')->assertSee('Belum pernah');
        $this->assertSame(['Agus'], $page->viewData('buyers')->pluck('name')->all());
        $this->assertSame(['Budi', 'Citra'], $page->viewData('nonBuyers')->pluck('name')->values()->all());

        // Periode lama: pembelian sesudahnya tidak dihitung sebagai "terakhir beli"
        $lama = $this->get('/distributions?period_id='.$april->id)->assertOk()->viewData('nonBuyers');
        $this->assertNull($lama->firstWhere('name', 'Agus')->last_dist_date);
    }
}
