<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\Period;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostPriceTest extends TestCase
{
    use RefreshDatabase;

    private array $opening = ['opening_stock' => 0, 'opening_cash' => 0, 'opening_penampung' => 0, 'opening_surplus' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        Courier::create(['name' => 'Epul']);
        Customer::create(['name' => 'Mae']);
    }

    /** Periode dengan 10 tabung terjual seharga 18.500 */
    private function periodWithSales(int $month, int $costPrice): Period
    {
        $this->post('/periods', ['year' => 2026, 'month' => $month, 'cost_price' => $costPrice] + $this->opening)->assertSessionHasNoErrors();
        $period = Period::where('month', $month)->sole();
        $period->distributions()->create([
            'courier_id' => 1, 'customer_id' => 1, 'dist_date' => sprintf('2026-%02d-05', $month),
            'qty' => 10, 'price_per_unit' => 18500, 'payment_status' => 'paid', 'paid_amount' => 185000,
        ]);

        return $period;
    }

    public function test_laba_tiap_bulan_memakai_harga_modalnya_sendiri(): void
    {
        $old = $this->periodWithSales(5, 16000);
        $new = $this->periodWithSales(6, 16500);

        $rows = $this->get('/distributions/compare')->assertOk()->assertSee('harga modal tiap periode')->viewData('rows')->keyBy('label');
        $this->assertSame(25000, $rows['Mei 2026']['untung']);
        $this->assertSame(20000, $rows['Juni 2026']['untung']);

        foreach ([[$old, 25000], [$new, 20000]] as [$period, $margin]) {
            $this->get("/periods/$period->id")->assertViewHas('grossMargin', $margin);
            $page = $this->get("/distributions?period_id=$period->id")->assertOk();
            $this->assertSame($margin, $page->viewData('summaryData')['allMargin']);
            $this->assertSame($margin, $page->viewData('dailyFull')[5]['margin']);
        }
    }

    public function test_mengubah_harga_modal_tidak_mengubah_bulan_lain(): void
    {
        $this->periodWithSales(5, 16000);
        $new = $this->periodWithSales(6, 16000);

        $this->put("/periods/$new->id", ['cost_price' => 17000] + $this->opening)->assertSessionHasNoErrors();

        $rows = $this->get('/distributions/compare')->viewData('rows')->keyBy('label');
        $this->assertSame(25000, $rows['Mei 2026']['untung']);
        $this->assertSame(15000, $rows['Juni 2026']['untung']);
    }

    public function test_harga_modal_terisi_dari_periode_sebelumnya_dan_dipakai_di_input_do(): void
    {
        $this->get('/periods/create')->assertOk()->assertViewHas('costPrice', 16000);

        $period = $this->periodWithSales(5, 16500);

        $this->get('/periods/create')->assertOk()->assertViewHas('costPrice', 16500);
        $this->get("/periods/$period->id/edit")->assertOk()->assertSee('name="cost_price" value="16500"', false);
        $this->get('/do/create')->assertOk()->assertSee('value="16500"', false);
    }

    public function test_harga_modal_wajib_dan_masuk_akal(): void
    {
        foreach ([null, 0, 165, 165000] as $price) {
            $this->post('/periods', ['year' => 2026, 'month' => 5, 'cost_price' => $price] + $this->opening)->assertSessionHasErrors('cost_price');
        }
        $this->assertDatabaseCount('periods', 0);
    }
}
