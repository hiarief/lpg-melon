<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Period;
use App\Services\CustomerDebt;
use App\Services\ProfitReport;

class DashboardController extends Controller
{
    /** Ringkasan keadaan sekarang dari periode yang sedang berjalan. */
    public function __invoke(ProfitReport $profit, CustomerDebt $debt)
    {
        $period = Period::resolve(null);
        $debts = $debt->totals();
        $unpaidDos = DeliveryOrder::payableFor($period);

        return view('dashboard.index', [
            'period'       => $period,
            'stock'        => $period->opening_stock + $period->totalDoQty() - $period->totalDistQty(),
            'cash'         => $period->cashBalance(),
            'penampung'    => $period->penampungBalance(),
            'savings'      => $period->totalSavingsBalance(),
            'soldToday'    => (int) $period->distributions()->whereDate('dist_date', now()->toDateString())->sum('qty'),
            'profit'       => $profit->row($period, $profit->expensesByPeriod(Period::all())->get($period->id, collect())),
            'unpaidDos'    => $unpaidDos,
            'unpaidDoValue' => (int) $unpaidDos->sum(fn ($d) => $d->remainingAmount()),
            'debts'        => $debts,
            'topDebtors'   => Customer::findMany($debts->take(5)->keys())->sortByDesc(fn ($c) => $debts[$c->id]),
        ]);
    }
}
