<?php

namespace App\Http\Controllers;

use App\Models\Period;
use App\Models\Outlet;
use App\Models\OutletContractPayment;
use App\Models\DeliveryOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class PeriodController extends Controller
{
    public function index()
    {
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();
        return view('periods.index', compact('periods'));
    }

    public function create()
    {
        $latest = Period::orderByDesc('year')->orderByDesc('month')->first();
        $suggested = $latest
            ? Carbon::create($latest->year, $latest->month)->addMonth()
            : Carbon::now()->startOfMonth();

        $outlets = Outlet::where('is_active', true)->get();

        // Hitung sisa stok dari periode sebelumnya
        $prevStockSisa = 0;
        if ($latest) {
            $prevStockSisa = $latest->opening_stock
                + $latest->totalDoQty()
                - $latest->totalDistQty();
        }

        // DO yang masih belum lunas, sama dengan yang bisa dibayar di Transfer
        $prevUnpaidDOs = $latest ? DeliveryOrder::payableFor($latest) : collect();

        $prevUnpaidQty = $prevUnpaidDOs->sum('qty');

        // Default carryover rows untuk Alpine (kosong jika sudah ada di sistem)
        $costPrice = $latest?->cost_price ?? Period::DEFAULT_COST_PRICE;
        $carryoverRows = [['outlet_id' => '', 'qty' => '', 'price_per_unit' => $costPrice]];

        // Saat create, belum ada existing carry-over (periode belum ada)
        $existingCarryoverDOs = collect();

        // Saldo awal = saldo akhir periode sebelumnya
        $saldoAwal = [
            'opening_cash'          => $latest?->cashBalance() ?? 0,
            'opening_penampung'     => $latest?->penampungBalance() ?? 0,
            'opening_surplus'       => (int) ($latest?->totalSavingsBalance() ?? 0),
        ];

        return view('periods.create', compact(
            'saldoAwal', 'costPrice',
            'suggested', 'latest', 'outlets',
            'prevStockSisa', 'prevUnpaidDOs', 'prevUnpaidQty',
            'carryoverRows', 'existingCarryoverDOs'
        ));
    }

    public function store(Request $request)
    {
        $this->buangBarisKosong($request);

        $request->validate([
            'year'                  => 'required|integer|min:2020|max:2100',
            'month'                 => ['required', 'integer', 'min:1', 'max:12', Rule::unique('periods')->where('year', $request->year)],
            'cost_price'            => 'required|integer|min:1000|max:100000',
            'opening_stock'         => 'required|integer|min:0|max:100000',
            'opening_cash'          => 'required|integer|between:-' . self::MAX_AMOUNT . ',' . self::MAX_AMOUNT,
            'opening_penampung'     => 'required|integer|between:-' . self::MAX_AMOUNT . ',' . self::MAX_AMOUNT,
            'opening_surplus'       => 'nullable|integer|min:0|max:' . self::MAX_AMOUNT,
            'carryover'             => 'nullable|array',
            'carryover.*.outlet_id'     => 'required_with:carryover|exists:outlets,id',
            'carryover.*.qty'           => 'required_with:carryover|integer|min:1|max:' . self::MAX_QTY,
            'carryover.*.price_per_unit'=> 'required_with:carryover|integer|min:1000|max:100000',
        ], ['month.unique' => 'Periode bulan itu sudah ada.']);

        $monthNames = [
            1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
            7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'
        ];

        // Hitung total carry-over qty untuk opening_do_unpaid_qty
        $carryovers = collect($request->carryover ?? [])->filter(fn($r) => !empty($r['outlet_id']) && $r['qty'] > 0);
        $carryoverQty = $carryovers->sum('qty');

        $period = DB::transaction(function () use ($request, $monthNames, $carryovers, $carryoverQty) {
            $period = Period::create([
                'year'                  => $request->year,
                'month'                 => $request->month,
                'label'                 => $monthNames[$request->month] . ' ' . $request->year,
                'status'                => 'open',
                'cost_price'            => $request->cost_price,
                'opening_stock'         => $request->opening_stock,
                'opening_cash'          => $request->opening_cash,
                'opening_penampung'     => $request->opening_penampung,
                'opening_surplus'       => $request->opening_surplus ?? 0,
                'opening_do_unpaid_qty' => $carryoverQty,
            ]);

            // Buat DO carry-over sebagai record nyata agar bisa dialokasikan di Transfer
            // Tanggal DO = hari terakhir bulan sebelumnya
            $lastDayPrevMonth = Carbon::create($request->year, $request->month, 1)->subDay()->format('Y-m-d');

            foreach ($carryovers as $row) {
                DeliveryOrder::create([
                    'period_id'      => $period->id,
                    'outlet_id'      => $row['outlet_id'],
                    'do_date'        => $lastDayPrevMonth,
                    'qty'            => $row['qty'],
                    'price_per_unit' => $row['price_per_unit'],
                    'payment_status' => 'unpaid',
                    'paid_amount'    => 0,
                    'notes'          => 'Carry-over piutang DO dari bulan sebelumnya',
                ]);
            }

            // Auto-generate contract payment records
            foreach (Outlet::where('contract_type', '!=', 'none')->where('is_active', true)->get() as $outlet) {
                OutletContractPayment::firstOrCreate(
                    ['period_id' => $period->id, 'outlet_id' => $outlet->id],
                    ['calculated_amount' => 0, 'paid_amount' => 0, 'status' => 'unpaid']
                );
            }

            return $period;
        });

        return redirect()->route('periods.show', $period)
            ->with('success', "Periode {$period->label} berhasil dibuat."
                . ($carryoverQty > 0 ? " {$carryoverQty} tabung DO carry-over dicatat." : ""));
    }

    public function edit(Period $period)
    {
        if ($period->status === 'closed') {
            return redirect()->route('periods.show', $period)
                ->with('error', 'Periode sudah ditutup, tidak bisa diedit.');
        }

        $outlets = Outlet::where('is_active', true)->get();

        // DO carry-over yang sudah tercatat di periode ini
        $existingCarryoverDOs = DeliveryOrder::with('outlet')
            ->where('period_id', $period->id)
            ->where('notes', 'like', '%Carry-over%')
            ->orderBy('do_date')
            ->get();

        // DO dari periode sebelumnya yang belum lunas (info saja)
        $prevPeriod = Period::whereRaw('year * 12 + month < ?', [$period->year * 12 + $period->month])
            ->orderByDesc('year')->orderByDesc('month')->first();

        $prevUnpaidDOs = collect();
        if ($prevPeriod) {
            $prevUnpaidDOs = DeliveryOrder::with('outlet')
                ->where('period_id', $prevPeriod->id)
                ->whereIn('payment_status', ['unpaid', 'partial'])
                ->where('notes', 'not like', '%Carry-over%')
                ->get();
        }

        $prevUnpaidQty  = $prevUnpaidDOs->sum('qty');
        $prevStockSisa  = 0; // tidak relevan saat edit
        $latest         = $prevPeriod;
        $suggested      = null; // tidak dipakai di edit
        $carryoverRows  = [['outlet_id' => '', 'qty' => '', 'price_per_unit' => $prevPeriod?->cost_price ?? $period->cost_price]];

        return view('periods.edit', compact(
            'period', 'outlets',
            'existingCarryoverDOs', 'prevUnpaidDOs', 'prevUnpaidQty',
            'prevStockSisa', 'latest', 'suggested', 'carryoverRows'
        ));
    }

    public function update(Request $request, Period $period)
    {
        if ($period->status === 'closed') {
            return redirect()->route('periods.show', $period)
                ->with('error', 'Periode sudah ditutup, tidak bisa diedit.');
        }

        $this->buangBarisKosong($request);

        $request->validate([
            'cost_price'            => 'required|integer|min:1000|max:100000',
            'opening_stock'         => 'required|integer|min:0|max:100000',
            'opening_cash'          => 'required|integer|between:-' . self::MAX_AMOUNT . ',' . self::MAX_AMOUNT,
            'opening_penampung'     => 'required|integer|between:-' . self::MAX_AMOUNT . ',' . self::MAX_AMOUNT,
            'opening_surplus'       => 'nullable|integer|min:0|max:' . self::MAX_AMOUNT,
            'carryover'             => 'nullable|array',
            'carryover.*.outlet_id'      => 'required_with:carryover|exists:outlets,id',
            'carryover.*.qty'            => 'required_with:carryover|integer|min:1|max:' . self::MAX_QTY,
            'carryover.*.price_per_unit' => 'required_with:carryover|integer|min:1000|max:100000',
        ]);

        $carryovers = collect($request->carryover ?? [])
            ->filter(fn($r) => !empty($r['outlet_id']) && ($r['qty'] ?? 0) > 0);

        DB::transaction(function () use ($request, $period, $carryovers) {
            // Update saldo awal
            $period->update($request->only(
                'cost_price', 'opening_stock', 'opening_cash',
                'opening_penampung'
            ) + ['opening_surplus' => $request->opening_surplus ?? 0]);

            // Tambahkan carry-over DO baru (jika ada)
            if ($carryovers->isNotEmpty()) {
                $lastDayPrevMonth = \Carbon\Carbon::create($period->year, $period->month, 1)
                    ->subDay()->format('Y-m-d');

                foreach ($carryovers as $row) {
                    DeliveryOrder::create([
                        'period_id'      => $period->id,
                        'outlet_id'      => $row['outlet_id'],
                        'do_date'        => $lastDayPrevMonth,
                        'qty'            => $row['qty'],
                        'price_per_unit' => $row['price_per_unit'],
                        'payment_status' => 'unpaid',
                        'paid_amount'    => 0,
                        'notes'          => 'Carry-over piutang DO dari bulan sebelumnya',
                    ]);
                }

                // Update opening_do_unpaid_qty
                $totalCarryoverQty = DeliveryOrder::where('period_id', $period->id)
                    ->where('notes', 'like', '%Carry-over%')
                    ->sum('qty');
                $period->update(['opening_do_unpaid_qty' => $totalCarryoverQty]);
            }
        });

        return redirect()->route('periods.show', $period)
            ->with('success', 'Periode berhasil diperbarui.'
                . ($carryovers->isNotEmpty() ? ' '.($carryovers->sum('qty')).' tabung carry-over ditambahkan.' : ''));
    }

    /** Baris carry-over yang pangkalannya tidak dipilih tidak ikut divalidasi. */
    private function buangBarisKosong(Request $request): void
    {
        $request->merge([
            'carryover' => array_values(array_filter(
                (array) $request->input('carryover', []),
                fn ($r) => ! empty($r['outlet_id'])
            )),
        ]);
    }

    public function show(Period $period)
    {
        $stockIn    = $period->totalDoQty();
        $stockOut   = $period->totalDistQty();
        $stockSisa  = $period->opening_stock + $stockIn - $stockOut;

        $totalSales  = $period->totalSales();
        $totalModal  = $stockOut * $period->cost_price;
        $grossMargin = $totalSales - $totalModal;

        $totalDeposited   = $period->totalCourierDeposits();
        $totalTransferred = $period->totalTransfers();
        $totalWithdrawn   = $period->penampungWithdrawals()->sum('amount');
        $penampungBalance = $period->penampungBalance();

        // Semua DO belum lunas (termasuk carry-over)
        $doUnpaid  = $period->deliveryOrders()->where('payment_status', 'unpaid')->sum('qty');
        $doPartial = $period->deliveryOrders()->where('payment_status', 'partial')->count();
        $doPaid    = $period->deliveryOrders()->where('payment_status', 'paid')->count();

        return view('periods.show', compact(
            'period',
            'stockIn', 'stockOut', 'stockSisa',
            'totalSales', 'totalModal', 'grossMargin',
            'totalDeposited', 'totalTransferred', 'totalWithdrawn', 'penampungBalance',
            'doUnpaid', 'doPartial', 'doPaid'
        ));
    }

    public function close(Period $period)
    {
        if ($period->status === 'closed') {
            return back()->with('error', 'Periode sudah ditutup.');
        }

        DB::transaction(fn () => $period->update(['status' => 'closed']));

        return redirect()->route('periods.index')
            ->with('success', "Periode {$period->label} berhasil ditutup.");
    }

    public function destroy(Period $period)
    {
        $latest = Period::orderByDesc('year')->orderByDesc('month')->first();
        if ($latest && $latest->id !== $period->id) {
            return back()->with('error', 'Hanya periode paling akhir yang boleh dihapus.');
        }

        $label = $period->label;

        DB::transaction(function () use ($period) {
            \App\Models\AccountTransfer::where('period_id', $period->id)->each(function ($tf) {
                $tf->deliveryOrders()->detach();
                $tf->delete();
            });

            $period->deliveryOrders()->delete();
            $period->distributions()->delete();
            $period->dailyExpenses()->delete();
            $period->courierDeposits()->delete();
            $period->penampungWithdrawals()->delete();
            $period->outletContractPayments()->delete();
            $period->delete();
        });

        return redirect()->route('periods.index')
            ->with('success', "Periode {$label} berhasil dihapus.");
    }
}
