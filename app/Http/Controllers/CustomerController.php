<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\CustomerDebt;

class CustomerController extends Controller
{
    public function index(CustomerDebt $debt)
    {
        $debts = $debt->totals();
        $customers = Customer::withSum('distributions as total_qty', 'qty')
            ->withMax('distributions as last_date', 'dist_date')
            ->orderBy('name')->get()
            ->sortByDesc(fn ($c) => $debts->get($c->id, 0));

        return view('customers.index', compact('customers', 'debts'));
    }

    public function show(Customer $customer, CustomerDebt $debt)
    {
        $all = $customer->distributions()->with('period')->get()->each->setRelation('customer', $customer);
        $outstanding = $debt->outstanding($all);
        $total = (int) $outstanding->sum('sisa');

        $months = $all->groupBy('period_id')
            ->map(fn ($rows) => [
                'period' => $rows->first()->period,
                'qty'    => (int) $rows->sum('qty'),
                'value'  => (int) $rows->sum(fn ($d) => $d->totalValue()),
                'paid'   => (int) $rows->sum('paid_amount'),
            ])
            ->sortByDesc(fn ($m) => $m['period']->year * 12 + $m['period']->month);

        return view('customers.show', [
            'customer'    => $customer,
            'outstanding' => $outstanding,
            'total'       => $total,
            'months'      => $months,
            'history'     => $customer->distributions()->orderByDesc('dist_date')->orderByDesc('id')->simplePaginate(50),
        ]);
    }
}
