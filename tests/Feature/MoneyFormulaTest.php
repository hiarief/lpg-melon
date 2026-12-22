<?php

namespace Tests\Feature;

use App\Models\AccountTransfer;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Outlet;
use App\Models\Period;
use App\Models\Saving;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Angka harapan di sini dihitung manual, jangan diganti dengan hasil keluaran aplikasi. */
class MoneyFormulaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Halaman Keuangan memakai DAY() milik MySQL, yang tidak ada di SQLite
        DB::connection()->getPdo()->sqliteCreateFunction('DAY', fn ($date) => (int) substr($date, 8, 2), 1);

        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
        Courier::create(['name' => 'Epul']);
        Outlet::create(['name' => 'Arief', 'contract_type' => 'none', 'contract_rate' => 0]);
        Outlet::create(['name' => 'Kedua', 'contract_type' => 'none', 'contract_rate' => 0]);
    }

    private function period(int $month, array $data = []): Period
    {
        return Period::create($data + ['year' => 2026, 'month' => $month, 'label' => "Bulan $month", 'status' => 'open']);
    }

    private function sell(Period $period, string $customer, int $day, int $qty, int $price, int $paid): void
    {
        $period->distributions()->create([
            'courier_id' => 1, 'customer_id' => Customer::firstOrCreate(['name' => $customer])->id,
            'dist_date' => sprintf('2026-%02d-%02d', $period->month, $day), 'qty' => $qty, 'price_per_unit' => $price,
            'payment_status' => $paid >= $qty * $price ? 'paid' : ($paid ? 'partial' : 'deferred'), 'paid_amount' => $paid,
        ]);
    }

    private function makeDo(Period $period, int $day, int $qty, array $data = []): DeliveryOrder
    {
        return $period->deliveryOrders()->create($data + [
            'outlet_id' => 1, 'do_date' => sprintf('2026-%02d-%02d', $period->month, $day), 'qty' => $qty,
            'price_per_unit' => 16000, 'payment_status' => 'unpaid', 'paid_amount' => 0,
        ]);
    }

    private function transfer(Period $period, int $day, int $amount): AccountTransfer
    {
        $this->post('/transfer/account', [
            'period_id' => $period->id, 'transfer_date' => sprintf('2026-%02d-%02d', $period->month, $day),
            'amount' => $amount, 'alloc_mode' => 'auto',
        ])->assertSessionHasNoErrors();

        return AccountTransfer::latest('id')->first();
    }

    /** Satu bulan lengkap dengan semua jenis transaksi. */
    private function fullMonth(): Period
    {
        $mei = $this->period(5, ['opening_stock' => 100, 'opening_cash' => 200000, 'opening_penampung' => 500000, 'opening_surplus' => 1000000]);
        $this->sell($mei, 'Mae', 5, 10, 18500, 185000);
        $this->sell($mei, 'Angga', 6, 20, 18000, 160000);
        $this->sell($mei, 'Rumah', 7, 2, 16000, 0);
        $this->sell($mei, 'Bocor', 8, 1, 16000, 0);
        $this->sell($mei, 'Epul', 9, 5, 18500, 100000); // lebih 7.500 untuk utang lama

        $mei->dailyExpenses()->create(['expense_date' => '2026-05-05', 'category' => 'bensin', 'amount' => 10000]);
        $mei->dailyExpenses()->create(['expense_date' => '2026-05-05', 'category' => 'gaji_kurir', 'amount' => 30000]); // milik April
        $mei->dailyExpenses()->create(['expense_date' => '2026-05-06', 'category' => 'rumah', 'amount' => 20000]);

        $this->makeDo($mei, 2, 10);
        $this->makeDo($mei, 1, 50, ['notes' => 'Carry-over piutang DO dari bulan sebelumnya', 'payment_status' => 'paid', 'paid_amount' => 800000]);
        $mei->courierDeposits()->create(['courier_id' => 1, 'deposit_date' => '2026-05-10', 'amount' => 300000, 'admin_fee' => 2500]);
        $this->transfer($mei, 11, 250000); // 160.000 melunasi DO, 90.000 jadi tabungan
        $mei->penampungWithdrawals()->create(['withdrawal_date' => '2026-05-12', 'amount' => 50000, 'notes' => 'pribadi']);

        $juni = $this->period(6);
        $juni->dailyExpenses()->create(['expense_date' => '2026-06-05', 'category' => 'gaji_kurir', 'amount' => 15000]); // milik Mei
        $juni->dailyExpenses()->create(['expense_date' => '2026-06-20', 'category' => 'ruko', 'amount' => 5000]);

        return $mei;
    }

    public function test_saldo_kas_penampung_dan_tabungan_sama_di_semua_halaman(): void
    {
        $mei = $this->fullMonth();

        // 200.000 + 445.000 dibayar pelanggan − 60.000 pengeluaran − 300.000 setoran − 2.500 admin
        $this->assertSame(282500, $mei->cashBalance());
        // 500.000 + 300.000 − 250.000 − 50.000
        $this->assertSame(500000, $mei->penampungBalance());
        $this->assertSame(1090000, $mei->totalSavingsBalance());

        $cashflow = $this->get("/cashflow?period_id=$mei->id")->assertOk();
        $this->assertSame(282500, $cashflow->viewData('netKas'));
        $this->assertSame(500000, $cashflow->viewData('finalBankBal'));
        $this->assertSame(200000, $cashflow->viewData('dailyBalance')[4]);
        $this->assertSame(345000, $cashflow->viewData('dailyBalance')[5]);
        $this->assertSame(800000, $cashflow->viewData('dailyBankBalance')[10]);
        $this->assertSame(77500, $cashflow->viewData('totalMargin'));

        $transfer = $this->get("/transfer?period_id=$mei->id")->assertOk();
        $this->assertSame(500000, $transfer->viewData('penampungNow'));
        $this->assertSame(500000, last($transfer->viewData('balanceRows'))['balance']);

        $this->get("/periods/$mei->id")->assertOk()
            ->assertViewHas('penampungBalance', 500000)
            ->assertViewHas('stockSisa', 72) // 100 + 10 − 38, carry-over bukan stok masuk
            ->assertViewHas('grossMargin', 77500);
    }

    public function test_untung_rugi_satu_bulan(): void
    {
        $this->fullMonth();

        $page = $this->get('/distributions/compare')->assertOk();
        $row = $page->viewData('rows')->firstWhere('label', 'Bulan 5');

        $this->assertSame(38, $row['qty']);
        $this->assertSame(685500, $row['penjualan']);
        $this->assertSame(608000, $row['modal']);
        $this->assertSame(16000, $row['bocor']);
        $this->assertSame(27500, $row['biayaLain']);  // bensin 10.000 + gaji Juni 15.000 + admin 2.500
        $this->assertSame(43500, $row['biayaUsaha']);
        $this->assertSame(34000, $row['untung']);     // 685.500 − 608.000 − 43.500
        $this->assertSame(52000, $row['pribadi']);    // rumah 20.000 + 2 tabung 32.000
        $this->assertSame(90000, $row['tabungan']);
        $this->assertSame(50000, $row['pemakaian']);
        $this->assertSame(-158000, $row['sisa']);
        $this->assertSame(200000, $row['piutang']);   // hanya Angga; Rumah dan Bocor tidak ditagih
        $this->assertSame(1090000, $row['saldoTabungan']);
        $this->assertFalse($row['belumGaji']);
        $this->assertSame(-5000, $page->viewData('rows')->firstWhere('label', 'Bulan 6')['untung']);
        $this->assertSame(30000, $page->viewData('biayaSebelumnya'));
    }

    public function test_piutang_sukmedi_jadi_biaya_kontrak_hanya_sampai_agustus(): void
    {
        $this->sell($this->period(8), 'Sukmedi', 5, 10, 18000, 80000);
        $this->sell($this->period(9), 'Sukmedi', 5, 10, 18000, 80000);

        $rows = $this->get('/distributions/compare')->assertOk()->viewData('rows')->keyBy('label');

        $this->assertSame([100000, 0, -80000], [$rows['Bulan 8']['kontrak'], $rows['Bulan 8']['piutang'], $rows['Bulan 8']['untung']]);
        $this->assertSame([0, 100000, 20000], [$rows['Bulan 9']['kontrak'], $rows['Bulan 9']['piutang'], $rows['Bulan 9']['untung']]);
    }

    public function test_transfer_melunasi_do_terlama_dulu_dan_sisanya_jadi_tabungan(): void
    {
        $mei = $this->period(5);
        $juni = $this->period(6);
        $baru = $this->makeDo($juni, 1, 10);
        $carry = $this->makeDo($juni, 3, 10, ['outlet_id' => 2, 'notes' => 'Carry-over piutang DO dari bulan sebelumnya']);
        $lama = $this->makeDo($mei, 20, 10);
        $sudahPindah = $this->makeDo($mei, 20, 10, ['outlet_id' => 2]); // utangnya sudah diwakili $carry

        $this->assertSame([$lama->id, $carry->id, $baru->id], DeliveryOrder::payableFor($juni)->pluck('id')->all());

        $first = $this->transfer($juni, 5, 400000);
        $status = fn () => collect([$lama, $carry, $baru, $sudahPindah])->map(fn ($d) => [$d->refresh()->payment_status, $d->paid_amount])->all();
        $this->assertSame([['paid', 160000], ['paid', 160000], ['partial', 80000], ['unpaid', 0]], $status());
        $this->assertSame([25, 0], [(int) $first->do_equivalent_qty, (int) $first->surplus]);

        $second = $this->transfer($juni, 6, 100000);
        $this->assertSame([['paid', 160000], ['paid', 160000], ['paid', 160000], ['unpaid', 0]], $status());
        $this->assertSame(20000, (int) $second->surplus);
        $this->assertSame(20000, (int) Saving::sole()->amount);

        $this->delete("/transfer/account/$second->id");
        $this->assertSame([['paid', 160000], ['paid', 160000], ['partial', 80000], ['unpaid', 0]], $status());
        $this->assertDatabaseCount('savings', 0);
    }

    public function test_bayar_sebagian_lalu_lunas(): void
    {
        $mei = $this->period(5);
        $this->sell($mei, 'Mae', 5, 10, 18500, 0);
        $dist = $mei->distributions()->sole();

        $this->post("/distributions/$dist->id/payment", ['paid_amount' => 100000])->assertSessionHasNoErrors();
        $this->assertSame(['partial', 85000], [$dist->refresh()->payment_status, $dist->remainingAmount()]);

        $this->post("/distributions/$dist->id/payment", ['paid_amount' => 85000])->assertSessionHasNoErrors();
        $this->assertSame(['paid', 0], [$dist->refresh()->payment_status, $dist->remainingAmount()]);
        $this->assertSame(185000, $mei->cashBalance());
    }

    public function test_dashboard_memakai_angka_yang_sama_dengan_halaman_lain(): void
    {
        $mei = $this->fullMonth();
        Period::where('month', 6)->update(['status' => 'closed']);
        $this->makeDo($mei, 20, 5);

        $page = $this->get('/')->assertOk()->assertSee('Bulan 5');
        foreach (['stock' => 77, 'cash' => 282500, 'penampung' => 500000, 'savings' => 1090000, 'unpaidDoValue' => 80000] as $key => $value) {
            $this->assertSame($value, $page->viewData($key), $key);
        }
        $this->assertSame(34000, $page->viewData('profit')['untung']);
        $this->assertSame([Customer::firstWhere('name', 'Angga')->id => 200000], $page->viewData('debts')->all());
    }

    public function test_dashboard_tanpa_periode_diarahkan_ke_periode(): void
    {
        $this->get('/')->assertRedirect('/periods');
    }

    public function test_kelebihan_bayar_hanya_melunasi_utang_yang_lebih_lama(): void
    {
        $mei = $this->period(5);
        $juni = $this->period(6);
        $this->sell($mei, 'Angga', 1, 10, 18000, 500000);  // lebih 320.000: utang sebelum ada aplikasi
        $this->sell($mei, 'Angga', 2, 10, 18000, 0);       // utang 180.000
        $this->sell($mei, 'Angga', 3, 10, 18000, 80000);   // utang 100.000
        $this->sell($juni, 'Angga', 4, 10, 18000, 380000); // lebih 200.000: lunas tgl 2, tgl 3 sisa 80.000
        $this->sell($juni, 'Angga', 5, 10, 18000, 0);      // utang baru 180.000
        $id = Customer::sole()->id;

        $page = $this->get("/customers/$id")->assertOk();
        $this->assertSame([80000, 180000], $page->viewData('outstanding')->pluck('sisa')->all());
        $this->assertSame(260000, $page->viewData('total'));
        $this->assertSame([$id => 260000], $this->get('/customers')->assertOk()->viewData('debts')->all());
    }

    public function test_bocor_rumah_dan_potongan_sukmedi_bukan_utang(): void
    {
        $agustus = $this->period(8);
        $september = $this->period(9);
        foreach (['Rumah', 'Bocor', 'Sukmedi'] as $name) {
            $this->sell($agustus, $name, 5, 1, 16000, 0);
        }
        $this->sell($september, 'Sukmedi', 5, 1, 18000, 0);

        $sukmedi = Customer::firstWhere('name', 'Sukmedi')->id;
        $this->assertSame([$sukmedi => 18000], $this->get('/customers')->assertOk()->viewData('debts')->all());
        $this->get('/customers/' . Customer::firstWhere('name', 'Rumah')->id)->assertOk()->assertViewHas('total', 0);
    }
}
