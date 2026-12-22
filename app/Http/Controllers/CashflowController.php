<?php

namespace App\Http\Controllers;

use App\Models\AccountTransfer;
use App\Models\CourierDeposit;
use App\Models\DailyExpense;
use App\Models\Distribution;
use App\Models\Period;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class CashflowController extends Controller
{
    const GAJI_PER_TABUNG = 500;
    const PIUTANG_CAIR_RATE = 0.30;   // 30% piutang diasumsikan cair

    // ═══════════════════════════════════════════════════════════════════════
    // INDEX
    // ═══════════════════════════════════════════════════════════════════════

    public function index(Request $request)
    {
        $period  = Period::resolve($request->period_id);
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $period->month, $period->year);
        $categories  = array_keys(DailyExpense::$categoryLabels);

        // ── Pengeluaran ─────────────────────────────────────────────────────
        $expenses       = DailyExpense::where('period_id', $period->id)
            ->orderBy('expense_date')->orderBy('category')->get();
        $expenseGrid    = [];
        $categoryTotals = array_fill_keys($categories, 0);
        $dayTotals      = array_fill(1, $daysInMonth, 0);

        foreach ($expenses as $e) {
            $day = $e->expense_date->day;
            $expenseGrid[$e->category][$day] = ($expenseGrid[$e->category][$day] ?? 0) + $e->amount;
            $categoryTotals[$e->category]    += $e->amount;
            $dayTotals[$day]                 += $e->amount;
        }

        // ── Penjualan & margin ──────────────────────────────────────────────
        $salesByDay = Distribution::where('period_id', $period->id)
            ->selectRaw('DAY(dist_date) as day, SUM(paid_amount) as total')
            ->groupBy('day')->pluck('total', 'day')->toArray();

        $marginByDay = Distribution::where('period_id', $period->id)
            ->selectRaw('
                DAY(dist_date) as day,
                SUM(qty * price_per_unit) as gross,
                SUM(qty) as total_qty,
                SUM((qty * price_per_unit) - (qty * ?)) as margin
            ', [$period->cost_price])
            ->groupBy('day')
            ->get()
            ->keyBy('day')
            ->map(fn($r) => [
                'gross'  => (int) $r->gross,
                'qty'    => (int) $r->total_qty,
                'margin' => (int) $r->margin, // ⛔ jangan pakai max(0) kalau mau konsisten full
            ])
            ->toArray();

        $totalMargin = array_sum(array_column($marginByDay, 'margin'));

        // ── Deposit & transfer ──────────────────────────────────────────────
        $depositsByDay = CourierDeposit::where('period_id', $period->id)
            ->selectRaw('DAY(deposit_date) as day, SUM(amount) as total, SUM(admin_fee) as total_admin')
            ->groupBy('day')->get()->keyBy('day')
            ->map(fn($r) => ['total' => (int) $r->total, 'admin' => (int) $r->total_admin])
            ->toArray();

        $transfersByDay = AccountTransfer::where('period_id', $period->id)
            ->selectRaw('DAY(transfer_date) as day, SUM(amount) as total, SUM(surplus) as total_surplus')
            ->groupBy('day')->get()->keyBy('day')
            ->map(fn($r) => ['total' => (int) $r->total, 'surplus' => (int) $r->total_surplus])
            ->toArray();

        $totalDeposits   = (int) array_sum(array_column($depositsByDay, 'total'));
        $totalAdminFees  = (int) array_sum(array_column($depositsByDay, 'admin'));
        $totalTransferred = (int) array_sum(array_column($transfersByDay, 'total'));
        $totalSurplus     = (int) array_sum(array_column($transfersByDay, 'surplus'));

        $withdrawalsByDay = $period->penampungWithdrawals()
            ->selectRaw('DAY(withdrawal_date) as day, SUM(amount) as total')
            ->groupBy('day')->pluck('total', 'day')
            ->map(fn($v) => (int) $v)->toArray();

        // ── Saldo pembuka ───────────────────────────────────────────────────
        $openingCash      = (int) $period->opening_cash;
        $openingPenampung = (int) $period->opening_penampung;

        // ── Running balance harian ──────────────────────────────────────────
        [$dailyBalance, $dailyBankBalance] = $this->calcDailyBalances(
            $daysInMonth, $salesByDay, $dayTotals,
            $depositsByDay, $transfersByDay,
            $openingCash, $openingPenampung, $withdrawalsByDay
        );

        // ── Agregat ─────────────────────────────────────────────────────────
        $totalExpense = (int) array_sum($categoryTotals);
        $totalIncome  = (int) array_sum($salesByDay);
        $totalMargin  = (int) array_sum(array_column($marginByDay, 'margin'));

        $netKas       = $dailyBalance[$daysInMonth];
        $finalBankBal = $dailyBankBalance[$daysInMonth];
        $netTotal     = $netKas + $finalBankBal;

        // ── Ringkasan cashflow (dihitung di controller) ──────────────────────
        $summary = $this->buildSummary(
            $openingCash, $totalIncome, $totalExpense,
            $totalDeposits, $totalAdminFees, $totalMargin,
            $netKas, $finalBankBal, $netTotal,
            $dailyBalance, $dailyBankBalance,
            $salesByDay, $dayTotals, $depositsByDay,
            $daysInMonth
        );

        return view('cashflow.index', compact(
            'period', 'periods', 'expenses', 'categories',
            'expenseGrid', 'categoryTotals', 'dayTotals',
            'salesByDay', 'marginByDay', 'daysInMonth',
            'totalExpense', 'totalIncome', 'totalMargin',
            'depositsByDay', 'totalDeposits', 'totalAdminFees',
            'transfersByDay', 'totalTransferred','totalSurplus', 'withdrawalsByDay',
            'openingCash', 'openingPenampung',
            'dailyBalance', 'dailyBankBalance',
            'netKas', 'finalBankBal', 'netTotal',
            'summary'
        ));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // STORE / UPDATE / DESTROY
    // ═══════════════════════════════════════════════════════════════════════

    public function store(Request $request)
    {
        $validated = $request->validate([
            'period_id'    => 'required|exists:periods,id',
            'expense_date' => Period::dateRules($request->period_id),
            'category'     => 'required|in:' . implode(',', array_keys(DailyExpense::$categoryLabels)),
            'amount'       => 'required|integer|min:1|max:' . self::MAX_AMOUNT,
            'description'  => 'nullable|string|max:255',
            'notes'        => 'nullable|string|max:1000',
        ]);

        $period = Period::findOrFail($validated['period_id']);
        abort_if($period->status === 'closed', 403, 'Periode sudah ditutup.');

        DB::transaction(fn () => DailyExpense::create($validated));
        return back()->with('success', 'Pengeluaran disimpan.');
    }

    public function bulkStore(Request $request)
    {
        $validated = $request->validate([
            'period_id'          => 'required|exists:periods,id',
            'expense_date'       => Period::dateRules($request->period_id),
            'rows'               => 'required|array|min:1',
            'rows.*.category'    => 'required|in:' . implode(',', array_keys(DailyExpense::$categoryLabels)),
            'rows.*.amount'      => 'required|integer|min:1|max:' . self::MAX_AMOUNT,
            'rows.*.description' => 'nullable|string|max:255',
        ]);

        $period = Period::findOrFail($validated['period_id']);
        abort_if($period->status === 'closed', 403, 'Periode sudah ditutup.');

        DB::transaction(function () use ($validated) {
            foreach ($validated['rows'] as $row) {
                DailyExpense::create([
                    'period_id'    => $validated['period_id'],
                    'expense_date' => $validated['expense_date'],
                    'category'     => $row['category'],
                    'amount'       => $row['amount'],
                    'description'  => $row['description'] ?? null,
                ]);
            }
        });

        return redirect()
            ->route('cashflow.index', ['period_id' => $validated['period_id']])
            ->with('success', count($validated['rows']) . ' pengeluaran berhasil disimpan.');
    }

    public function update(Request $request, DailyExpense $expense)
    {
        $validated = $request->validate([
            'expense_date' => Period::dateRules($expense->period_id),
            'category'     => 'required|in:' . implode(',', array_keys(DailyExpense::$categoryLabels)),
            'amount'       => 'required|integer|min:1|max:' . self::MAX_AMOUNT,
            'description'  => 'nullable|string|max:255',
            'notes'        => 'nullable|string|max:1000',
        ]);

        DB::transaction(fn () => $expense->update($validated));
        return back()->with('success', 'Pengeluaran diupdate.');
    }

    public function destroy(DailyExpense $expense)
    {
        $periodId = $expense->period_id;
        DB::transaction(fn () => $expense->delete());
        return redirect()->route('cashflow.index', ['period_id' => $periodId])
            ->with('success', 'Pengeluaran dihapus.');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════════════════════

    /** Hitung saldo KAS dan BANK per hari */
    private function calcDailyBalances(
        int $daysInMonth,
        array $salesByDay, array $dayTotals,
        array $depositsByDay, array $transfersByDay,
        int $openingCash, int $openingPenampung, array $withdrawalsByDay
    ): array {
        $cashBal = [];
        $bankBal = [];
        $runCash = $openingCash;
        $runBank = $openingPenampung;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $runCash += ($salesByDay[$day] ?? 0)
                - ($dayTotals[$day] ?? 0)
                - ($depositsByDay[$day]['total'] ?? 0)
                - ($depositsByDay[$day]['admin'] ?? 0);
            $runBank += ($depositsByDay[$day]['total'] ?? 0)
                - ($transfersByDay[$day]['total'] ?? 0)
                - ($withdrawalsByDay[$day] ?? 0);

            $cashBal[$day] = $runCash;
            $bankBal[$day] = $runBank;
        }

        return [$cashBal, $bankBal];
    }

    /** Ringkasan cashflow untuk blade (menghindari kalkulasi di view) */
    private function buildSummary(
        int $openingCash, int $totalIncome, int $totalExpense,
        int $totalDeposits, int $totalAdminFees, int $totalMargin,
        int $netKas, int $finalBankBal, int $netTotal,
        array $dailyBalance, array $dailyBankBalance,
        array $salesByDay, array $dayTotals, array $depositsByDay,
        int $daysInMonth
    ): array {
        $totalAvailable  = $openingCash + $totalIncome;
        $totalKasKeluar  = $totalExpense + $totalDeposits + $totalAdminFees;
        $totalSurplusAll = 0; // dihitung di luar jika diperlukan

        // Hari aktif
        $cfActiveDays = max(1, collect(range(1, $daysInMonth))->filter(fn($d) =>
            ($salesByDay[$d] ?? 0) > 0 || ($dayTotals[$d] ?? 0) > 0 ||
            ($depositsByDay[$d]['total'] ?? 0) > 0
        )->count());

        // Rata-rata per hari aktif
        $avg = fn(int $total) => round($total / $cfActiveDays);

        // Rata-rata saldo harian KAS
        $avgDailyCashBal = collect(range(1, $daysInMonth))
            ->filter(fn($d) => ($salesByDay[$d] ?? 0) > 0 || ($dayTotals[$d] ?? 0) > 0
                || ($depositsByDay[$d]['total'] ?? 0) > 0)
            ->map(fn($d) => $dailyBalance[$d])->avg() ?? 0;

        // Rata-rata saldo harian BANK
        $avgDailyBankBal = collect(range(1, $daysInMonth))
            ->filter(fn($d) => ($depositsByDay[$d]['total'] ?? 0) > 0)
            ->map(fn($d) => $dailyBankBalance[$d])->avg() ?? 0;

        // Rasio operasional: expense ÷ margin kotor (0-100%, >100% berarti rugi operasional)
        $rasioOperasional = round($totalMargin > 0 ? $totalExpense / $totalMargin * 100 : 0, 1);
        $rasioGross       = $totalAvailable > 0 ? $totalKasKeluar / $totalAvailable * 100 : 0;
        return [
            'totalAvailable'    => $totalAvailable,
            'totalKasKeluar'    => $totalKasKeluar,
            'cfActiveDays'      => $cfActiveDays,
            'avgSales'          => $avg($totalIncome),
            'avgExpense'        => $avg($totalExpense),
            'avgDeposit'        => $avg($totalDeposits),
            'avgAdminFee'       => $avg($totalAdminFees),
            'avgNet'            => $avg($netKas),
            'avgDailyCashBal'   => round($avgDailyCashBal),
            'avgDailyBankBal'   => round($avgDailyBankBal),
            'rasioOperasional'  => round($rasioOperasional, 1),
            'rasioGross'        => round($rasioGross, 1),
        ];
    }
}
