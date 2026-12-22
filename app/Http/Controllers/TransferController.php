<?php

namespace App\Http\Controllers;

use App\Models\AccountTransfer;
use App\Models\Courier;
use App\Models\CourierDeposit;
use App\Models\DeliveryOrder;
use App\Models\PenampungWithdrawal;
use App\Models\Period;
use App\Models\Saving;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransferController extends Controller
{
    // ────────────────────────────────────────────────────────────────
    //  PUBLIC ACTIONS
    // ────────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $period  = Period::findOrFail($request->period_id ?? Period::current()?->id);
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();

        $couriers  = Courier::where('is_active', true)->get();
        $deposits  = CourierDeposit::with('courier')
            ->where('period_id', $period->id)
            ->orderBy('deposit_date')
            ->get();
        $transfers = AccountTransfer::with('deliveryOrders.outlet')
            ->where('period_id', $period->id)
            ->orderBy('transfer_date')
            ->get();

        $withdrawals = $period->penampungWithdrawals()->orderBy('withdrawal_date')->get();

        // Unpaid DOs (period ini + sebelumnya)
        [$unpaidDOs, $prevUnpaidDOs, $allUnpaidDOs] = $this->resolveUnpaidDOs($period);

        // Hitung total piutang DO sebelum agregat
        $totalPiutangDO = $allUnpaidDOs->sum(fn($d) => $d->remainingAmount());

        // Agregat utama
        $totals = $this->calculateTotals($period, $deposits, $transfers, $totalPiutangDO);

        // Data untuk chart
        $chartData = $this->buildChartData($deposits, $transfers, $withdrawals, $period->opening_penampung, $period);

        // Indikator kesehatan
        $indicators = $this->buildIndicators($totals);

        // Mutasi / riwayat saldo
        $balanceRows = $this->buildBalanceRows($period->opening_penampung, $deposits, $transfers, $withdrawals);

        return view('transfer.index', array_merge(
            compact('period', 'periods', 'couriers', 'deposits', 'transfers','totalPiutangDO',
                    'unpaidDOs', 'prevUnpaidDOs', 'allUnpaidDOs',
                    'balanceRows', 'chartData', 'indicators', 'withdrawals'),
            $totals
        ));
    }

    public function storeDeposit(Request $request)
    {
        $data = $request->validate([
            'period_id'    => 'required|exists:periods,id',
            'courier_id'   => 'required|exists:couriers,id',
            'deposit_date' => 'required|date',
            'amount'       => 'required|integer|min:1',
            'admin_fee'    => 'nullable|integer|min:0',
            'reference_no' => 'nullable|string|max:100',
            'notes'        => 'nullable|string',
        ]);

        $period = Period::findOrFail($data['period_id']);
        abort_if($period->status === 'closed', 422, 'Periode sudah ditutup.');

        CourierDeposit::create([
            ...$data,
            'admin_fee' => (int) ($data['admin_fee'] ?? 0),
        ]);

        return back()->with('success', 'Setoran kurir disimpan.');
    }

    public function storeTransfer(Request $request)
    {
        $data = $request->validate([
            'period_id'                    => 'required|exists:periods,id',
            'transfer_date'                => 'required|date',
            'amount'                       => 'required|integer|min:1',
            'notes'                        => 'nullable|string',
            'alloc_mode'                   => 'required|in:auto,manual',
            'do_allocations'               => 'nullable|array',
            'do_allocations.*.do_id'       => 'required_if:alloc_mode,manual|exists:delivery_orders,id',
            'do_allocations.*.amount'      => 'required_if:alloc_mode,manual|integer|min:1',
        ]);

        $period = Period::findOrFail($data['period_id']);
        abort_if($period->status === 'closed', 422, 'Periode sudah ditutup.');

        if ($data['alloc_mode'] === 'manual') {
            DeliveryOrder::validateAllocations($data['do_allocations'] ?? [], (int) $data['amount'], $period);
        }

        DB::transaction(function () use ($data) {
            $transfer = AccountTransfer::create([
                'period_id'        => $data['period_id'],
                'transfer_date'    => $data['transfer_date'],
                'amount'           => $data['amount'],
                'do_equivalent_qty'=> 0,
                'surplus'          => 0,
                'notes'            => $data['notes'] ?? null,
            ]);

            [$doEquivQty, $surplus] = $data['alloc_mode'] === 'auto'
                ? $this->allocateAuto($transfer, $data['amount'], (int) $data['period_id'])
                : $this->allocateManual($transfer, $data['amount'], $data['do_allocations'] ?? []);

            $transfer->update(['do_equivalent_qty' => $doEquivQty, 'surplus' => $surplus]);

            if ($surplus > 0) {
                Saving::create([
                    'period_id'           => $data['period_id'],
                    'account_transfer_id' => $transfer->id,
                    'entry_date'          => $data['transfer_date'],
                    'type'                => 'in',
                    'amount'              => $surplus,
                    'description'         => 'Surplus transfer ' . $data['transfer_date']
                                            . ($data['notes'] ? ' — ' . $data['notes'] : ''),
                ]);
            }
        });

        return back()->with('success', 'Transfer disimpan & status DO otomatis diperbarui.');
    }

    public function storeWithdrawal(Request $request)
    {
        $period = Period::findOrFail($request->period_id);
        abort_if($period->status === 'closed', 403, 'Periode sudah ditutup.');

        $awal = Carbon::create($period->year, $period->month, 1);

        $data = $request->validate([
            'withdrawal_date' => ['required', 'date', 'after_or_equal:'.$awal->toDateString(), 'before_or_equal:'.$awal->copy()->endOfMonth()->toDateString()],
            'amount'          => 'required|integer|min:1',
            'notes'           => 'required|string|max:255',
        ]);

        $period->penampungWithdrawals()->create($data);

        return back()->with('success', 'Pemakaian penampung dicatat.');
    }

    public function destroyWithdrawal(PenampungWithdrawal $withdrawal)
    {
        abort_if($withdrawal->period->status === 'closed', 403, 'Periode sudah ditutup.');
        $withdrawal->delete();

        return back()->with('success', 'Catatan pemakaian penampung dihapus.');
    }

    public function destroyDeposit(CourierDeposit $deposit)
    {
        $periodId = $deposit->period_id;
        $deposit->delete();

        return redirect()->route('transfer.index', ['period_id' => $periodId])
            ->with('success', 'Setoran dihapus.');
    }

    public function destroyTransfer(AccountTransfer $transfer)
    {
        $periodId = $transfer->period_id;

        DB::transaction(function () use ($transfer) {
            $doIds = $transfer->deliveryOrders()->pluck('delivery_orders.id');
            $transfer->deliveryOrders()->detach();
            Saving::where('account_transfer_id', $transfer->id)->delete();
            $transfer->delete();

            DeliveryOrder::whereIn('id', $doIds)->get()->each->recalcPayment();
        });

        return redirect()->route('transfer.index', ['period_id' => $periodId])
            ->with('success', 'Transfer dihapus & status DO dikembalikan.');
    }

    // ────────────────────────────────────────────────────────────────
    //  PRIVATE HELPERS — ALOKASI
    // ────────────────────────────────────────────────────────────────

    /** Alokasi otomatis: lunasi DO terlama dulu; sisa menjadi surplus. */
    private function allocateAuto(AccountTransfer $transfer, int $amount, int $periodId): array
    {
        $remaining = $amount;
        $doEquivQty = 0;

        $doList = DeliveryOrder::payableFor(Period::findOrFail($periodId));

        foreach ($doList as $do) {
            if ($remaining <= 0) break;

            $allocAmount = min($remaining, $do->remainingAmount());
            if ($allocAmount <= 0) continue;

            $transfer->deliveryOrders()->attach($do->id, ['amount_allocated' => $allocAmount]);
            $remaining  -= $allocAmount;
            $doEquivQty += intdiv($allocAmount, $do->price_per_unit);
            $do->recalcPayment();
        }

        return [$doEquivQty, $remaining]; // sisa = surplus
    }

    /** Alokasi manual per-DO sesuai input pengguna. */
    private function allocateManual(AccountTransfer $transfer, int $amount, array $allocations): array
    {
        $remaining  = $amount;
        $doEquivQty = 0;

        foreach ($allocations as $alloc) {
            $do = DeliveryOrder::find($alloc['do_id']);
            if (! $do) continue;

            $allocAmount = min((int) $alloc['amount'], $do->remainingAmount());
            if ($allocAmount <= 0) continue;

            $transfer->deliveryOrders()->attach($do->id, ['amount_allocated' => $allocAmount]);
            $remaining  -= $allocAmount;
            $doEquivQty += intdiv($allocAmount, $do->price_per_unit);
            $do->recalcPayment();
        }

        return [$doEquivQty, max(0, $remaining)];
    }

    // ────────────────────────────────────────────────────────────────
    //  PRIVATE HELPERS — KALKULASI & TRANSFORMASI DATA
    // ────────────────────────────────────────────────────────────────

    /**
     * Kembalikan [unpaidDOs, prevUnpaidDOs, allUnpaidDOs].
     * allUnpaidDOs sudah diurutkan: prev period (belum di-carry-over) →
     * carry-over → bulan ini. Tidak ada double-count piutang.
     */
    private function resolveUnpaidDOs(Period $period): array
    {
        $allUnpaidDOs = DeliveryOrder::payableFor($period);

        [$currentDOs, $prevUnpaidDOs] = $allUnpaidDOs->partition(fn ($d) => (int) $d->period_id === $period->id);
        $unpaidDOs = $currentDOs->reject(fn ($d) => str_contains($d->notes ?? '', 'Carry-over'));

        return [$unpaidDOs->values(), $prevUnpaidDOs->values(), $allUnpaidDOs];
    }

    /**
     * Hitung semua angka agregat; kembalikan sebagai array asosiatif
     * agar bisa di-merge langsung ke compact().
     */
    private function calculateTotals(Period $period, Collection $deposits, Collection $transfers, int $totalPiutangDO = 0): array
    {
        $totalDeposited     = $deposits->sum('amount');
        $totalAdmin         = $deposits->sum('admin_fee');
        $totalNominal       = $deposits->sum(fn($d) => $d->amount + $d->admin_fee);
        $totalBersih        = $totalDeposited;
        $totalTransferred   = $transfers->sum('amount');
        $totalTransferQty   = $transfers->sum('do_equivalent_qty');
        $totalSurplus       = $transfers->sum('surplus');
        $penampungNow       = $period->penampungBalance();

        // Utilisasi: seberapa besar dari penampung sudah tersalurkan
        $utilisasiBar = ($period->opening_penampung + $totalDeposited) > 0
            ? min(round($totalTransferred / ($period->opening_penampung + $totalDeposited) * 100), 100)
            : 0;

        return compact(
            'totalDeposited', 'totalAdmin', 'totalNominal', 'totalBersih',
            'totalTransferred', 'totalTransferQty', 'totalSurplus',
            'penampungNow', 'utilisasiBar', 'totalPiutangDO'
        );
    }

    /**
     * Bangun data tren harian dan komposisi per kurir untuk chart.
     * Mengembalikan satu array $chartData yang siap di-json_encode di Blade.
     */
    private function buildChartData(Collection $deposits, Collection $transfers, Collection $withdrawals, int $openingBalance, Period $period): array
    {
        $daysInMonth = Carbon::create($period->year, $period->month)->daysInMonth;

        // Indeks per hari
        $depByDay = [];
        $adminByDay = [];
        foreach ($deposits as $d) {
            $day = $d->deposit_date->day;
            $depByDay[$day] = ($depByDay[$day] ?? 0) + $d->amount;
            $adminByDay[$day] = ($adminByDay[$day] ?? 0) + $d->admin_fee;
        }

        $tfByDay = [];
        foreach ($transfers as $t) {
            $day = $t->transfer_date->day;
            $tfByDay[$day] = ($tfByDay[$day] ?? 0) + $t->amount;
        }

        $outByDay = [];
        foreach ($withdrawals as $w) {
            $day = $w->withdrawal_date->day;
            $outByDay[$day] = ($outByDay[$day] ?? 0) + $w->amount;
        }

        // Hanya hari yang ada aktivitas
        $trendLabels = $trendDep = $trendTf = $trendAdmin = $trendSaldo = [];
        $saldoRun = $openingBalance;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dep = $depByDay[$d] ?? 0;
            $tf  = $tfByDay[$d]  ?? 0;
            $admin = $adminByDay[$d] ?? 0;
            $out = $outByDay[$d] ?? 0;
            if ($dep > 0 || $tf > 0 || $admin > 0 || $out > 0) {
                $saldoRun += $dep - $tf - $out;
                $trendLabels[]  = $d;
                $trendDep[]     = $dep;
                $trendTf[]      = $tf;
                $trendAdmin[]   = $admin;
                $trendSaldo[]   = $saldoRun;
            }
        }

        // Komposisi per kurir
        $kurirMap = [];
        foreach ($deposits as $d) {
            $name = $d->courier->name;
            $kurirMap[$name] = ($kurirMap[$name] ?? 0) + $d->amount;
        }
        arsort($kurirMap);

        return [
            'trendLabels'  => $trendLabels,
            'trendDep'     => $trendDep,
            'trendTf'      => $trendTf,
            'trendAdmin'   => $trendAdmin,
            'trendSaldo'   => $trendSaldo,
            'kurirNames'   => array_keys($kurirMap),
            'kurirTotals'  => array_values($kurirMap),
        ];
    }

    /**
     * Bangun indikator kesehatan finansial.
     * Setiap item: [label, nilai (string), catatan, persentase bar (0–100), warna CSS].
     */
    private function buildIndicators(array $totals): array
    {
        $utilisasi  = $totals['totalDeposited'] > 0
            ? round($totals['totalTransferred'] / $totals['totalDeposited'] * 100)
            : 0;

        $rasioAdmin = $totals['totalDeposited'] > 0
            ? round($totals['totalAdmin'] / $totals['totalDeposited'] * 100, 2)
            : 0;

        // Piutang DO sebagai % dari (piutang + transfer) — semakin rendah semakin sehat
        $piutangPct = ($totals['totalPiutangDO'] ?? 0) > 0
            && ($totals['totalPiutangDO'] + $totals['totalTransferred']) > 0
            ? round($totals['totalPiutangDO'] / ($totals['totalPiutangDO'] + $totals['totalTransferred']) * 100)
            : 0;

        return compact('utilisasi', 'rasioAdmin', 'piutangPct');
    }

    /**
     * Hasilkan baris mutasi rekening penampung berurutan berdasarkan tanggal,
     * dengan kolom saldo berjalan.
     */
    private function buildBalanceRows(int $opening, Collection $deposits, Collection $transfers, Collection $withdrawals): array
    {
        $events = collect();

        foreach ($deposits as $d) {
            $events->push([
                'date'   => $d->deposit_date,
                'type'   => 'in',
                'amount' => $d->amount,
                'desc'   => 'Setoran Kurir (' . $d->courier->name . ')',
            ]);
        }

        foreach ($transfers as $t) {
            $events->push([
                'date'   => $t->transfer_date,
                'type'   => 'out',
                'amount' => $t->amount,
                'desc'   => 'Transfer ke Rek Utama',
            ]);
        }

        foreach ($withdrawals as $w) {
            $events->push([
                'date'   => $w->withdrawal_date,
                'type'   => 'out',
                'amount' => $w->amount,
                'desc'   => 'Pemakaian: ' . $w->notes,
            ]);
        }

        $runningBalance = $opening;
        $rows = [];

        foreach ($events->sortBy('date') as $event) {
            $runningBalance += $event['type'] === 'in' ? $event['amount'] : -$event['amount'];
            $rows[] = $event + ['balance' => $runningBalance];
        }

        return $rows;
    }
}
