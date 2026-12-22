<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Outlet;
use App\Models\Period;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PeriodDateTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        $this->period = $this->makePeriod(5, 'Mei 2026');
        Outlet::create(['name' => 'Arief']);
        Customer::create(['name' => 'Mae']);
        Courier::create(['name' => 'Epul']);
    }

    private function makePeriod(int $month, string $label, string $status = 'open'): Period
    {
        return Period::create(['year' => 2026, 'month' => $month, 'label' => $label, 'status' => $status]);
    }

    /** [url, tabel, kolom tanggal, isian lain] */
    public static function inputs(): array
    {
        $sale = ['customer_id' => 1, 'qty' => 1, 'price_per_unit' => 18000, 'payment_status' => 'paid'];

        return [
            'DO' => ['/do', 'delivery_orders', 'do_date', ['outlet_id' => 1, 'qty' => 1, 'price_per_unit' => 16000]],
            'distribusi' => ['/distributions', 'distributions', 'dist_date', ['courier_id' => 1] + $sale],
            'distribusi bulk' => ['/distributions/bulk', 'distributions', 'dist_date', ['courier_id' => 1, 'rows' => [$sale]]],
            'pengeluaran' => ['/cashflow', 'daily_expenses', 'expense_date', ['category' => 'bensin', 'amount' => 1000]],
            'pengeluaran bulk' => ['/cashflow/bulk', 'daily_expenses', 'expense_date', ['rows' => [['category' => 'bensin', 'amount' => 1000]]]],
            'setoran' => ['/transfer/deposit', 'courier_deposits', 'deposit_date', ['courier_id' => 1, 'amount' => 1000]],
            'transfer' => ['/transfer/account', 'account_transfers', 'transfer_date', ['amount' => 1000, 'alloc_mode' => 'auto']],
            'pemakaian penampung' => ['/transfer/withdrawal', 'penampung_withdrawals', 'withdrawal_date', ['amount' => 1000, 'notes' => 'uji']],
            'tabungan' => ['/savings', 'savings', 'entry_date', ['type' => 'in', 'amount' => 1000]],
        ];
    }

    #[DataProvider('inputs')]
    public function test_tanggal_harus_di_dalam_bulan_periode(string $url, string $table, string $field, array $data): void
    {
        $data['period_id'] = $this->period->id;

        foreach (['2026-04-30', '2026-06-01'] as $date) {
            $this->post($url, [$field => $date] + $data)->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount($table, 0);

        foreach (['2026-05-01', '2026-05-31'] as $date) {
            $this->post($url, [$field => $date] + $data)->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertDatabaseCount($table, 2);
    }

    public function test_edit_juga_menolak_tanggal_di_luar_bulan_kecuali_do_carry_over(): void
    {
        $base = ['period_id' => $this->period->id, 'outlet_id' => 1, 'qty' => 1, 'price_per_unit' => 16000];
        $do = DeliveryOrder::create($base + ['do_date' => '2026-05-02']);
        $carry = DeliveryOrder::create($base + ['do_date' => '2026-04-30', 'notes' => 'Carry-over piutang']);
        $dist = $this->period->distributions()->create(['courier_id' => 1, 'customer_id' => 1, 'dist_date' => '2026-05-02', 'qty' => 1, 'price_per_unit' => 18000]);
        $expense = $this->period->dailyExpenses()->create(['expense_date' => '2026-05-02', 'category' => 'bensin', 'amount' => 1000]);

        $this->put("/do/$do->id", ['outlet_id' => 1, 'do_date' => '2026-06-01', 'qty' => 2, 'price_per_unit' => 16000])->assertSessionHasErrors('do_date');
        $this->put("/distributions/$dist->id", ['courier_id' => 1, 'customer_id' => 1, 'dist_date' => '2026-06-01', 'qty' => 2, 'price_per_unit' => 18000, 'payment_status' => 'paid'])->assertSessionHasErrors('dist_date');
        $this->put("/cashflow/$expense->id", ['expense_date' => '2026-06-01', 'category' => 'bensin', 'amount' => 2])->assertSessionHasErrors('expense_date');

        $this->put("/do/$carry->id", ['outlet_id' => 1, 'do_date' => '2026-04-30', 'qty' => 2, 'price_per_unit' => 16000, 'notes' => 'Carry-over piutang'])->assertSessionHasNoErrors();
        $this->assertSame(2, $carry->fresh()->qty);
    }

    public function test_menu_membuka_periode_terakhir_jika_tidak_ada_yang_buka(): void
    {
        $this->period->update(['status' => 'closed']);
        $this->makePeriod(6, 'Juni 2026', 'closed');

        foreach (['/do', '/distributions', '/transfer', '/savings'] as $url) {
            $this->get($url)->assertOk()->assertViewHas('period', fn ($p) => $p->label === 'Juni 2026');
        }
    }

    public function test_menu_diarahkan_ke_periode_jika_belum_ada_periode(): void
    {
        $this->period->delete();

        foreach (['/do', '/distributions', '/cashflow', '/transfer', '/savings', '/export'] as $url) {
            $this->get($url)->assertRedirect('/periods')->assertSessionHas('error');
        }
    }

    public function test_periode_yang_tidak_ada_tetap_404(): void
    {
        $this->get('/do?period_id=999')->assertNotFound();
    }

    public function test_isian_tanggal_kosong_jika_hari_ini_di_luar_bulan(): void
    {
        $this->travelTo('2026-05-31');
        $this->assertSame('2026-05-31', $this->period->defaultDate());
        $this->travelTo('2026-06-01');
        $this->assertSame('', $this->period->defaultDate());
    }

    public function test_isian_tanggal_memakai_wib(): void
    {
        // Jam 01.00 WIB tanggal 2, di UTC masih tanggal 1
        $this->travelTo(new \DateTimeImmutable('2026-05-01 18:00:00 UTC'));
        $this->assertSame('2026-05-02', $this->period->defaultDate());
    }
}
