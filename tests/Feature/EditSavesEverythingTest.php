<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Distribution;
use App\Models\Outlet;
use App\Models\OutletContractPayment;
use App\Models\Period;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditSavesEverythingTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        $this->period = Period::create(['year' => 2026, 'month' => 5, 'label' => 'Mei 2026', 'status' => 'open']);
        foreach (['Lama', 'Baru'] as $name) {
            Outlet::create(['name' => "Pangkalan $name", 'contract_type' => 'per_do', 'contract_rate' => 1000]);
            Customer::create(['name' => "Pelanggan $name"]);
            Courier::create(['name' => "Kurir $name", 'wage_per_unit' => 500]);
        }
    }

    private function dist(int $paid): Distribution
    {
        return $this->period->distributions()->create([
            'courier_id' => 1, 'customer_id' => 1, 'dist_date' => '2026-05-02', 'qty' => 10, 'price_per_unit' => 18000,
            'payment_status' => 'paid', 'paid_amount' => $paid,
        ]);
    }

    private function editDist(Distribution $dist, array $data)
    {
        return $this->put("/distributions/$dist->id", $data + [
            'courier_id' => 1, 'customer_id' => 1, 'dist_date' => '2026-05-02', 'qty' => 10, 'price_per_unit' => 18000, 'payment_status' => 'paid',
        ])->assertSessionHasNoErrors();
    }

    public function test_ganti_pangkalan_do_tersimpan_dan_kontrak_keduanya_dihitung_ulang(): void
    {
        $data = ['outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 10, 'price_per_unit' => 16000];
        $this->post('/do', ['period_id' => $this->period->id] + $data);
        $do = DeliveryOrder::sole();

        $this->put("/do/$do->id", ['outlet_id' => 2] + $data)->assertSessionHasNoErrors();

        $this->assertSame(2, (int) $do->fresh()->outlet_id);
        $contract = OutletContractPayment::pluck('calculated_amount', 'outlet_id');
        $this->assertSame([0, 10000], [(int) $contract[1], (int) $contract[2]]);
    }

    public function test_ganti_kurir_dan_pelanggan_distribusi_tersimpan(): void
    {
        $dist = $this->dist(180000);
        $this->editDist($dist, ['courier_id' => 2, 'customer_id' => 2]);
        $this->assertSame([2, 2], [(int) $dist->fresh()->courier_id, (int) $dist->fresh()->customer_id]);
    }

    public function test_kelebihan_bayar_tidak_hilang_saat_catatan_lunas_diedit(): void
    {
        $dist = $this->dist(200000); // tagihan 180.000, lebih 20.000 untuk utang lama

        $this->editDist($dist, ['notes' => 'bayar utang lama']);
        $this->assertSame(200000, (int) $dist->fresh()->paid_amount);

        $this->editDist($dist, ['qty' => 11]);
        $this->assertSame(218000, (int) $dist->fresh()->paid_amount);
    }

    public function test_lunas_pas_mengikuti_tagihan_baru_saat_jumlah_diperbaiki(): void
    {
        $dist = $this->dist(180000);
        $this->editDist($dist, ['qty' => 8]);
        $this->assertSame(144000, (int) $dist->fresh()->paid_amount);
    }

    public function test_status_aktif_data_master_bisa_dimatikan_dan_dinyalakan_lagi(): void
    {
        foreach ([
            '/master/outlets/1' => [Outlet::class, ['contract_type' => 'none', 'contract_rate' => 0]],
            '/master/customers/1' => [Customer::class, ['type' => 'regular']],
            '/master/couriers/1' => [Courier::class, ['wage_per_unit' => 500]],
        ] as $url => [$model, $data]) {
            $this->put($url, ['name' => 'Uji'] + $data)->assertSessionHasNoErrors();
            $this->assertEquals(0, $model::find(1)->is_active);
            $this->get('/master')->assertOk()->assertSee(url($url));

            $this->put($url, ['name' => 'Uji', 'is_active' => 1] + $data)->assertSessionHasNoErrors();
            $this->assertEquals(1, $model::find(1)->is_active);
        }
    }

    public function test_data_lama_yang_dinonaktifkan_tetap_ada_di_laporan_tapi_tidak_di_input_baru(): void
    {
        $dist = $this->dist(180000);
        $do = DeliveryOrder::create(['period_id' => $this->period->id, 'outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 10, 'price_per_unit' => 16000]);
        Customer::whereKey(1)->update(['is_active' => 0]);
        Courier::whereKey(1)->update(['is_active' => 0]);
        Outlet::whereKey(1)->update(['is_active' => 0]);

        $page = $this->get('/distributions')->assertOk();
        $this->assertSame(20000, $page->viewData('summaryData')['allMargin']);
        $this->get('/do')->assertOk()->assertViewHas('outlets', fn ($o) => $o->contains('id', 1));

        $this->get("/distributions/$dist->id/edit")->assertSee('Pelanggan Lama')->assertSee('Kurir Lama');
        $this->get("/do/$do->id/edit")->assertSee('Pangkalan Lama');

        $this->get('/distributions/create')->assertDontSee('Pelanggan Lama')->assertDontSee('Kurir Lama');
        $this->get('/do/create')->assertDontSee('Pangkalan Lama');
    }

    public function test_edit_periode_menampilkan_do_bulan_lalu_yang_belum_lunas(): void
    {
        $juni = Period::create(['year' => 2026, 'month' => 6, 'label' => 'Juni 2026', 'status' => 'open']);
        $do = DeliveryOrder::create(['period_id' => $this->period->id, 'outlet_id' => 1, 'do_date' => '2026-05-30', 'qty' => 10, 'price_per_unit' => 16000, 'payment_status' => 'unpaid']);

        $this->get("/periods/$juni->id/edit")->assertOk()->assertSee('DO yang masih belum lunas')->assertSee('30/05/2026');

        $do->update(['payment_status' => 'paid', 'paid_amount' => 160000]);
        $this->get("/periods/$juni->id/edit")->assertOk()->assertDontSee('DO yang masih belum lunas');
    }
}
