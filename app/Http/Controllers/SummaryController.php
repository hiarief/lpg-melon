<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AccountTransfer;
use App\Models\Courier;
use App\Models\CourierDeposit;
use App\Models\DailyExpense;
use App\Models\DeliveryOrder;
use App\Models\Distribution;
use App\Models\ExternalDebt;
use App\Models\Outlet;
use App\Models\OutletContractPayment;
use App\Models\Period;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    public function index(Request $request)
    {
        $periodId = $request->period_id ?? Period::current()?->id;
        $period = Period::findOrFail($periodId);
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();
        $outlets = Outlet::where('is_active', true)->get();

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $period->month, $period->year);

        $dayTotals      = array_fill(1, $daysInMonth, 0);

        // ─── STOK ───────────────────────────────────────────────────────
        // DO murni bulan ini (EXCLUDE carry-over — carry-over sudah ada di opening_stock)
        $doByOutlet = DeliveryOrder::where('period_id', $period->id)->where(fn($q) => $q->whereNull('notes')->orWhere('notes', 'not like', '%Carry-over%'))->selectRaw('outlet_id, SUM(qty) as total_qty')->groupBy('outlet_id')->pluck('total_qty', 'outlet_id');
        // DO carry-over (ditampilkan terpisah sebagai info, BUKAN stok masuk)
        $doCarryoverByOutlet = DeliveryOrder::where('period_id', $period->id)->where('notes', 'like', '%Carry-over%')->selectRaw('outlet_id, SUM(qty) as total_qty')->groupBy('outlet_id')->pluck('total_qty', 'outlet_id');

        $totalDoQty = $doByOutlet->sum(); // DO baru bulan ini saja
        $totalCarryoverQty = $doCarryoverByOutlet->sum(); // piutang bawaan (info)
        $totalDistQty = Distribution::where('period_id', $period->id)->sum('qty');

        // Stok: sisa bulan lalu + DO baru bulan ini - distribusi
        // Carry-over TIDAK dihitung karena itu piutang pembayaran, bukan stok fisik baru
        $stockSisa = $period->opening_stock + $totalDoQty - $totalDistQty;

        // ─── PENJUALAN ──────────────────────────────────────────────────
        $salesByCustomer = Distribution::with('customer')->where('period_id', $period->id)->selectRaw('customer_id, SUM(qty) as total_qty, SUM(qty * price_per_unit) as total_value, SUM(paid_amount) as total_paid')->groupBy('customer_id')->get();

        $totalSales = $salesByCustomer->sum('total_value');
        $totalModal = $totalDistQty * 16000;
        $grossMargin = $totalSales - $totalModal;

        // ─── CASHFLOW HARIAN ────────────────────────────────────────────
        $expensesByCategory = DailyExpense::where('period_id', $period->id)->selectRaw('category, SUM(amount) as total')->groupBy('category')->pluck('total', 'category');

        $totalExpense = $expensesByCategory->sum();
        $netCashflow = $period->opening_cash + $totalSales - $totalExpense;


        // Surplus per transfer (tabungan di rek utama, dipecah per tanggal)
        $surplusTransfers = AccountTransfer::where('period_id', $period->id)
            ->where('surplus', '>', 0)
            ->orderBy('transfer_date')
            ->get(['transfer_date', 'amount', 'surplus', 'notes']);
        $totalSurplus = $surplusTransfers->sum('surplus');

        // ─── PIUTANG DO ──────────────────────────────────────────────────
        // Sumber yang sama dengan halaman Transfer: DO lama yang sudah
        // dipindah ke carry-over tidak dihitung lagi.
        $allUnpaidDOs = DeliveryOrder::payableFor($period);
        [$unpaidDOs, $prevUnpaidDOs] = $allUnpaidDOs->partition(fn($d) => (int) $d->period_id === $period->id);
        $carryoverUnpaidDOs = $unpaidDOs->filter(fn($d) => str_contains($d->notes ?? '', 'Carry-over'));

        $unpaidDoValue = $unpaidDOs->sum(fn($d) => $d->remainingAmount());
        $carryoverUnpaidValue = $carryoverUnpaidDOs->sum(fn($d) => $d->remainingAmount());
        $prevUnpaidValue = $prevUnpaidDOs->sum(fn($d) => $d->remainingAmount());
        $piutangDOTotal = $allUnpaidDOs->sum(fn($d) => $d->remainingAmount());

        // Tabel per pangkalan: nilai & terbayar dari DO periode ini (termasuk
        // carry-over), piutang dari daftar yang sama dengan total piutang.
        $periodDOs = DeliveryOrder::where('period_id', $period->id)->get();
        $doNilaiByOutlet = $periodDOs->groupBy('outlet_id')->map(fn($r) => $r->sum(fn($d) => $d->totalValue()));
        $doBayarByOutlet = $periodDOs->groupBy('outlet_id')->map(fn($r) => (int) $r->sum('paid_amount'));
        $doPiutangByOutlet = $allUnpaidDOs->groupBy('outlet_id')->map(fn($r) => $r->sum(fn($d) => $d->remainingAmount()));
        $grandDoValue = $doNilaiByOutlet->sum();
        $grandBayarDO = $doBayarByOutlet->sum();
        $nilaiDoBaru = $periodDOs->reject(fn($d) => str_contains($d->notes ?? '', 'Carry-over'))->sum(fn($d) => $d->totalValue());

        // ─── KONTRAK PANGKALAN ───────────────────────────────────────────
        $contractPayments = OutletContractPayment::with('outlet')->where('period_id', $period->id)->get();

        // ─── GAJI KURIR ──────────────────────────────────────────────────
        $couriers = Courier::where('is_active', true)->get();
        $courierWages = [];
        foreach ($couriers as $c) {
            $qty = Distribution::where('period_id', $period->id)->where('courier_id', $c->id)->sum('qty');
            $courierWages[$c->id] = [
                'name' => $c->name,
                'qty' => $qty,
                'wage' => $qty * $c->wage_per_unit,
            ];
        }
        $depositsByDay = CourierDeposit::where('period_id', $period->id)
            ->selectRaw('DAY(deposit_date) as day, SUM(amount) as total, SUM(admin_fee) as total_admin')
            ->groupBy('day')->get()->keyBy('day')
            ->map(fn($r) => ['total' => (int)$r->total, 'admin' => (int)$r->total_admin])->toArray();

        $totalDeposits  = array_sum(array_column($depositsByDay, 'total'));
        $totalAdminFees = array_sum(array_column($depositsByDay, 'admin'));

        $salesByDay = Distribution::where('period_id', $period->id)
            ->selectRaw('DAY(dist_date) as day, SUM(paid_amount) as total')
            ->groupBy('day')->pluck('total', 'day')->toArray();
        $openingCash      = (int) $period->opening_cash;
        $runningCash  = $openingCash;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $runningCash += ($salesByDay[$day] ?? 0)
                - ($dayTotals[$day] ?? 0)
                - ($depositsByDay[$day]['total'] ?? 0)
                - ($depositsByDay[$day]['admin'] ?? 0);
            $dailyBalance[$day] = $runningCash;
        }

        // ─── PENAMPUNG & TRANSFER ────────────────────────────────────────
        $totalDeposited = $period->totalCourierDeposits();
        $totalTransferred = AccountTransfer::where('period_id', $period->id)->sum('amount');
        $penampungBalance = $period->penampungBalance();

        $totalIncome  = array_sum($salesByDay);
        // ─── EXTERNAL DEBT ────────────────────────────────────────────────
        $externalIn = ExternalDebt::where('period_id', $period->id)->where('type', 'in')->sum('amount');
        $externalOut = ExternalDebt::where('period_id', $period->id)->where('type', 'out')->sum('amount');
        $externalNet = $period->opening_external_debt + $externalIn - $externalOut;

        $transfers = AccountTransfer::with('deliveryOrders.outlet')->where('period_id', $period->id)->orderBy('transfer_date')->get();

        return view('summary.index', compact('period', 'periods', 'outlets', 'doByOutlet', 'doCarryoverByOutlet', 'totalDoQty', 'totalCarryoverQty', 'totalDistQty', 'stockSisa', 'salesByCustomer', 'totalSales', 'totalModal', 'grossMargin', 'expensesByCategory', 'totalExpense', 'netCashflow', 'totalDeposited', 'totalTransferred', 'penampungBalance', 'surplusTransfers', 'totalSurplus', 'unpaidDOs', 'unpaidDoValue', 'carryoverUnpaidDOs', 'carryoverUnpaidValue', 'prevUnpaidDOs', 'prevUnpaidValue', 'contractPayments', 'courierWages', 'externalIn', 'externalOut', 'externalNet','totalIncome','totalDeposits','totalAdminFees', 'piutangDOTotal','grandDoValue','grandBayarDO','nilaiDoBaru','doNilaiByOutlet','doBayarByOutlet','doPiutangByOutlet'));
    }
}