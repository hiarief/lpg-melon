<?php

namespace Tests\Feature;

use App\Models\AccountTransfer;
use App\Models\Courier;
use App\Models\CourierDeposit;
use App\Models\Customer;
use App\Models\DailyExpense;
use App\Models\DeliveryOrder;
use App\Models\Distribution;
use App\Models\Outlet;
use App\Models\OutletContractPayment;
use App\Models\Period;
use App\Models\Saving;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafeStoreTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    private array $opening = ['cost_price' => 16000, 'opening_stock' => 0, 'opening_cash' => 0, 'opening_penampung' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        $this->period = Period::create(['year' => 2026, 'month' => 5, 'label' => 'Mei 2026', 'status' => 'open']);
        Outlet::create(['name' => 'Arief', 'contract_type' => 'per_do', 'contract_rate' => 1000]);
        Customer::create(['name' => 'Mae']);
        Courier::create(['name' => 'Epul']);
    }

    /** Buat penulisan ke-$nth pada model gagal, seperti koneksi database putus di tengah jalan. */
    private function failOn(string $model, string $event, int $nth = 1): void
    {
        $count = 0;
        $model::$event(function () use (&$count, $nth) {
            if (++$count === $nth) {
                throw new \RuntimeException('putus di tengah jalan');
            }
        });
    }

    private function makeDo(array $data = []): DeliveryOrder
    {
        return DeliveryOrder::create($data + [
            'period_id' => $this->period->id, 'outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 10, 'price_per_unit' => 16000,
            'payment_status' => 'unpaid', 'paid_amount' => 0,
        ]);
    }

    private function transfer(DeliveryOrder $do, int $amount, ?int $allocated = null)
    {
        return $this->post('/transfer/account', [
            'period_id' => $this->period->id, 'transfer_date' => '2026-05-03', 'amount' => $amount, 'alloc_mode' => 'manual',
            'do_allocations' => [['do_id' => $do->id, 'amount' => $allocated ?? $amount]],
        ]);
    }

    // ── Transaction: gagal di tengah berarti tidak ada yang tersimpan ──

    public function test_distribusi_bulk_batal_semua_jika_satu_baris_gagal(): void
    {
        $this->failOn(Distribution::class, 'creating', 2);
        $row = ['customer_id' => 1, 'qty' => 1, 'price_per_unit' => 18000, 'payment_status' => 'paid'];

        $this->post('/distributions/bulk', ['period_id' => $this->period->id, 'courier_id' => 1, 'dist_date' => '2026-05-02', 'rows' => [$row, $row]])->assertStatus(500);
        $this->assertDatabaseCount('distributions', 0);
    }

    public function test_pengeluaran_bulk_batal_semua_jika_satu_baris_gagal(): void
    {
        $this->failOn(DailyExpense::class, 'creating', 2);
        $row = ['category' => 'bensin', 'amount' => 1000];

        $this->post('/cashflow/bulk', ['period_id' => $this->period->id, 'expense_date' => '2026-05-02', 'rows' => [$row, $row]])->assertStatus(500);
        $this->assertDatabaseCount('daily_expenses', 0);
    }

    public function test_periode_baru_batal_semua_jika_do_lama_gagal(): void
    {
        $this->failOn(DeliveryOrder::class, 'creating', 2);
        $row = ['outlet_id' => 1, 'qty' => 5, 'price_per_unit' => 16000];

        $this->post('/periods', ['year' => 2026, 'month' => 6, 'carryover' => [$row, $row]] + $this->opening)->assertStatus(500);
        $this->assertDatabaseCount('periods', 1);
        $this->assertDatabaseCount('delivery_orders', 0);
    }

    public function test_edit_periode_batal_semua_jika_do_lama_gagal(): void
    {
        $this->failOn(DeliveryOrder::class, 'creating');

        $this->put("/periods/{$this->period->id}", [
            'opening_cash' => 999, 'carryover' => [['outlet_id' => 1, 'qty' => 5, 'price_per_unit' => 16000]],
        ] + $this->opening)->assertStatus(500);
        $this->assertSame(0, (int) $this->period->fresh()->opening_cash);
    }

    public function test_hapus_periode_batal_semua_jika_gagal_di_akhir(): void
    {
        $this->transfer($this->makeDo(), 160000);
        CourierDeposit::create(['period_id' => $this->period->id, 'courier_id' => 1, 'deposit_date' => '2026-05-02', 'amount' => 1000, 'admin_fee' => 0]);
        $this->failOn(Period::class, 'deleting');

        $this->delete("/periods/{$this->period->id}")->assertStatus(500);
        foreach (['periods', 'delivery_orders', 'account_transfers', 'account_transfer_do', 'courier_deposits'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
    }

    public function test_do_batal_jika_hitungan_kontrak_gagal(): void
    {
        $do = $this->makeDo();
        $this->failOn(OutletContractPayment::class, 'saving');
        $this->post('/do', ['period_id' => $this->period->id, 'outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 5, 'price_per_unit' => 16000])->assertStatus(500);
        $this->assertDatabaseCount('delivery_orders', 1);

        OutletContractPayment::flushEventListeners();
        $this->failOn(OutletContractPayment::class, 'saving');
        $this->put("/do/$do->id", ['outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 7, 'price_per_unit' => 16000])->assertStatus(500);
        $this->assertSame(10, $do->fresh()->qty);

        OutletContractPayment::flushEventListeners();
        $this->failOn(OutletContractPayment::class, 'saving');
        $this->delete("/do/$do->id")->assertStatus(500);
        $this->assertModelExists($do);
    }

    public function test_transfer_batal_semua_jika_tabungan_gagal(): void
    {
        $do = $this->makeDo();
        $this->failOn(Saving::class, 'creating');

        $this->transfer($do, 170000, 160000)->assertStatus(500);
        $this->assertDatabaseCount('account_transfers', 0);
        $this->assertDatabaseCount('account_transfer_do', 0);
        $this->assertSame('unpaid', $do->fresh()->payment_status);
    }

    // ── Validasi ──

    public function test_periode_kembar_ditolak_dengan_pesan_jelas(): void
    {
        $this->post('/periods', ['year' => 2026, 'month' => 5] + $this->opening)->assertSessionHasErrors(['month' => 'Periode bulan itu sudah ada.']);
        $this->post('/periods', ['year' => 2027, 'month' => 5] + $this->opening)->assertSessionHasNoErrors();
    }

    public function test_salah_ketik_kelebihan_nol_ditolak_dengan_pesan_indonesia(): void
    {
        $this->post('/cashflow', ['period_id' => $this->period->id, 'expense_date' => '2026-05-02', 'category' => 'bensin', 'amount' => 1000000000])
            ->assertSessionHasErrors(['amount' => 'Nominal maksimal 100000000.']);
        $this->post('/do', ['period_id' => $this->period->id, 'outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 1200, 'price_per_unit' => 16000])
            ->assertSessionHasErrors(['qty' => 'Jumlah tabung maksimal 1000.']);
        $this->post('/distributions/bulk', ['period_id' => $this->period->id, 'courier_id' => 1, 'dist_date' => '2026-05-02', 'rows' => [
            ['customer_id' => 1, 'qty' => 1, 'price_per_unit' => 180000, 'payment_status' => 'paid'],
        ]])->assertSessionHasErrors(['rows.0.price_per_unit' => 'Harga di baris input maksimal 25000.']);
    }

    public function test_nilai_do_tidak_boleh_di_bawah_yang_sudah_dibayar(): void
    {
        $do = $this->makeDo();
        $this->transfer($do, 160000)->assertSessionHasNoErrors();

        $this->put("/do/$do->id", ['outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 9, 'price_per_unit' => 16000])->assertSessionHasErrors('qty');
        $this->put("/do/$do->id", ['outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 11, 'price_per_unit' => 16000])->assertSessionHasNoErrors();
        $this->assertSame('partial', $do->fresh()->payment_status);
    }

    public function test_penanda_carry_over_tidak_bisa_dihapus_atau_dibuat_dari_catatan(): void
    {
        $data = ['outlet_id' => 1, 'do_date' => '2026-05-02', 'qty' => 10, 'price_per_unit' => 16000];
        $carry = $this->makeDo(['do_date' => '2026-04-30', 'notes' => 'Carry-over piutang']);
        $do = $this->makeDo();

        $this->put("/do/$carry->id", ['notes' => 'lunas'] + $data)->assertSessionHasErrors('notes');
        $this->put("/do/$do->id", ['notes' => 'carry-over'] + $data)->assertSessionHasErrors('notes');
        $this->put("/do/$do->id", ['notes' => 'titipan'] + $data)->assertSessionHasNoErrors();
    }

    public function test_transfer_manual_wajib_memilih_do_dan_tidak_membayar_dua_kali(): void
    {
        $this->post('/transfer/account', ['period_id' => $this->period->id, 'transfer_date' => '2026-05-03', 'amount' => 1000, 'alloc_mode' => 'manual'])
            ->assertSessionHasErrors('do_allocations');

        $do = $this->makeDo();
        $this->transfer($do, 160000)->assertSessionHasNoErrors();
        $this->transfer($do, 160000)->assertSessionHasErrors('do_allocations');
        $this->assertSame(1, AccountTransfer::count());
    }

    public function test_pembayaran_pelanggan_tidak_boleh_melebihi_sisa(): void
    {
        $dist = $this->period->distributions()->create([
            'courier_id' => 1, 'customer_id' => 1, 'dist_date' => '2026-05-02', 'qty' => 2, 'price_per_unit' => 18000,
            'payment_status' => 'deferred', 'paid_amount' => 0,
        ]);
        $url = "/distributions/$dist->id/payment";

        $this->post($url, ['paid_amount' => 10000])->assertSessionHasNoErrors();
        $this->assertSame('partial', $dist->fresh()->payment_status);
        $this->post($url, ['paid_amount' => 26001])->assertSessionHasErrors(['paid_amount' => 'Nominal melebihi sisa tagihan Rp 26.000.']);
        $this->post($url, ['paid_amount' => 26000])->assertSessionHasNoErrors();
        $this->assertSame('paid', $dist->fresh()->payment_status);
        $this->assertSame(36000, (int) $dist->fresh()->paid_amount);
    }

    public function test_simpan_data_master_tetap_berfungsi(): void
    {
        foreach (['/master/outlets' => ['contract_type' => 'none', 'contract_rate' => 0], '/master/customers' => ['type' => 'regular'], '/master/couriers' => ['wage_per_unit' => 500]] as $url => $data) {
            $this->post($url, ['name' => 'Baru'] + $data)->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->put("$url/1", ['name' => 'Ganti'] + $data)->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->post($url, $data)->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
        }
    }
}
