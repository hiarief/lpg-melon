<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CourierDeposit;
use App\Models\DailyExpense;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Distribution;
use App\Models\Period;
use App\Models\Saving;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;

class DistributionController extends Controller
{
    // ══════════════════════════════════════════════════════════════
    // 📄 HALAMAN UTAMA
    // ══════════════════════════════════════════════════════════════

    public function index(Request $request)
    {
        $period  = Period::resolve($request->period_id);
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();

        $distributions = Distribution::with(['customer', 'courier'])
            ->where('period_id', $period->id)
            ->orderBy('dist_date')
            ->orderBy('customer_id')
            ->get();

        // Yang nonaktif tetap tampil jika punya data di periode ini
        $customers   = Customer::where('is_active', true)
            ->orWhereHas('distributions', fn ($q) => $q->where('period_id', $period->id))
            ->orderBy('name')->get();
        // Rekap hanya memuat yang bertransaksi; sisanya tampil di daftar terpisah
        [$buyers, $nonBuyers] = $customers->partition(fn ($c) => $distributions->contains('customer_id', $c->id));
        $nonBuyers->loadMax(['distributions as last_dist_date' => fn ($q) => $q
            ->where('dist_date', '<', sprintf('%04d-%02d-01', $period->year, $period->month))], 'dist_date');
        $couriers    = Courier::where('is_active', true)->get();
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $period->month, $period->year);
        $totalDoQty  = $this->getTotalDoQty($period);

        $grid           = $this->buildGrid($distributions);
        $customerTotals = $this->buildCustomerTotals($customers, $distributions, $period->cost_price);

        $chartData      = $this->buildDailyChartData($grid, $daysInMonth);
        $summaryData    = $this->buildSummaryData($customerTotals, $chartData, $daysInMonth);

        $dailyFull = $this->buildFullDailyBreakdown($grid, $daysInMonth, $period->cost_price);

        $customerOptions = $this->customerOptions($period);

        return view('distributions.index', compact(
            'customerOptions',
            'period', 'periods', 'distributions',
            'customers', 'buyers', 'nonBuyers', 'couriers', 'daysInMonth',
            'grid', 'customerTotals', 'totalDoQty',
            'summaryData',
            'dailyFull',
        ));
    }

    /** Ringkasan antar periode: DO yang harus dibayar, untung/rugi, rincian pengeluaran. */
    public function compare()
    {
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();

        // Pengeluaran pribadi: ditampilkan terpisah, tidak dihitung sebagai kerugian usaha
        $pribadiKeys = ['rumah', 'tabungan'];

        // Gaji, sewa ruko, dan kontrak yang dibayar tanggal 1–10 adalah biaya bulan kerja sebelumnya
        $dibayarBelakangan = ['gaji_kurir', 'ruko', 'kontrak_pangkalan'];
        $periodByMonth = $periods->keyBy(fn ($p) => sprintf('%04d-%02d', $p->year, $p->month));

        $expensesByPeriod = DailyExpense::all()->groupBy(function ($e) use ($dibayarBelakangan, $periodByMonth) {
            if (! in_array($e->category, $dibayarBelakangan) || $e->expense_date->day > 10) {
                return $e->period_id;
            }

            // 0 = bulan kerjanya belum punya periode (sebelum pencatatan dimulai)
            return $periodByMonth->get($e->expense_date->copy()->subMonthNoOverflow()->format('Y-m'))?->id ?? 0;
        });

        $rows = $periods->map(function ($period) use ($pribadiKeys, $expensesByPeriod) {
            $dists    = Distribution::with('customer')->where('period_id', $period->id)->get();
            $expenses = $expensesByPeriod->get($period->id, collect());

            $kategori = $expenses->groupBy('category')->map(fn ($r) => (int) $r->sum('amount'));
            $adminFee = (int) CourierDeposit::where('period_id', $period->id)->sum('admin_fee');
            if ($adminFee > 0) {
                $kategori['admin_tf'] = $adminFee;
            }

            // Pemakaian rumah tidak pernah ditagih: dianggap lunas, dicatat sebagai diambil pribadi
            $belumRumah = (int) $dists->filter(fn ($d) => $d->customer?->name === 'Rumah')->sum(fn ($d) => $d->remainingAmount());
            // Sampai Agustus 2026 piutang Sukmedi dipotong dari bayaran kontraknya, jadi itu biaya kontrak
            // Nilai bersih: sebagian baris kelebihan bayar karena sekalian mencicil piutang sebelumnya
            $sukmedi = $period->year * 12 + $period->month <= 2026 * 12 + 8
                ? $dists->filter(fn ($d) => $d->customer?->name === 'Sukmedi')
                : collect();
            $potongKontrak = max(0, (int) $sukmedi->sum(fn ($d) => $d->totalValue() - $d->paid_amount));
            // Tabung bocor tidak akan ada yang membayar: kerugian usaha, bukan piutang
            $bocor = (int) $dists->filter(fn ($d) => $d->customer?->name === 'Bocor')->sum(fn ($d) => $d->remainingAmount());

            foreach (['rumah' => $belumRumah, 'kontrak_pangkalan' => $potongKontrak, 'bocor' => $bocor] as $key => $nilai) {
                if ($nilai > 0) {
                    $kategori[$key] = ($kategori[$key] ?? 0) + $nilai;
                }
            }

            $qty        = (int) $dists->sum('qty');
            $penjualan  = (int) $dists->sum(fn ($d) => $d->totalValue());
            $modal      = $qty * $period->cost_price;
            $pribadi    = (int) $kategori->only($pribadiKeys)->sum();
            $biayaUsaha = (int) $kategori->sum() - $pribadi;
            $untung     = $penjualan - $modal - $biayaUsaha;
            // Dari menu Tabungan. Pengambilan tabungan tidak dikurangkan lagi agar tidak dihitung dua kali
            $tabungan   = (int) Saving::where('period_id', $period->id)->where('type', 'in')->sum('amount');

            $pemakaian = (int) $period->penampungWithdrawals()->sum('amount');

            return [
                'label'      => $period->label,
                'qty'        => $qty,
                'penjualan'  => $penjualan,
                'modal'      => $modal,
                'biayaUsaha' => $biayaUsaha,
                // Dipisah agar terlihat di tabel; ketiganya berjumlah sama dengan biayaUsaha
                'kontrak'    => (int) $kategori->get('kontrak_pangkalan', 0),
                'bocor'      => (int) $kategori->get('bocor', 0),
                'biayaLain'  => $biayaUsaha - (int) $kategori->only(['kontrak_pangkalan', 'bocor'])->sum(),
                'untung'     => $untung,
                'pribadi'    => $pribadi,
                'tabungan'   => $tabungan,
                'saldoTabungan' => (int) $period->totalSavingsBalance(),
                'pemakaian'  => $pemakaian,
                'sisa'       => $untung - $tabungan - $pribadi - $pemakaian,
                'piutang'    => (int) $dists->sum(fn ($d) => $d->remainingAmount()) - $belumRumah - $bocor - (int) $sukmedi->sum(fn ($d) => $d->remainingAmount()),
                'kategori'   => $kategori,
                'belumGaji'  => $qty > 0 && ! $kategori->has('gaji_kurir'),
            ];
        });

        $harusBayar = $periods->isEmpty() ? collect() : DeliveryOrder::payableFor($periods->first());

        $labels = DailyExpense::$categoryLabels + ['admin_tf' => 'Biaya admin transfer', 'bocor' => 'Tabung bocor'];
        $dipakai = $rows->flatMap(fn ($r) => $r['kategori']->keys())->unique();
        $labels = collect($labels)->only($dipakai->all());

        return view('distributions.compare', [
            'carryOver'       => $this->buildCarryOverRows($periods, $harusBayar),
            'rows'            => $rows,
            // Sama dengan kartu "Saldo tabungan sekarang" di halaman Tabungan
            'saldoTabungan'   => (int) ((Period::current() ?? $periods->first())?->totalSavingsBalance() ?? 0),
            'harusBayar'      => $harusBayar,
            'totalHarusBayar' => (int) $harusBayar->sum(fn ($d) => $d->remainingAmount()),
            'totalUntung'     => (int) $rows->where('untung', '>', 0)->sum('untung'),
            'totalRugi'       => (int) abs($rows->where('untung', '<', 0)->sum('untung')),
            'kategoriUsaha'   => $labels->except($pribadiKeys),
            'kategoriPribadi' => $labels->only($pribadiKeys),
            // Satu angka jika semua periode sama, null jika berbeda-beda
            'hpp'             => $periods->pluck('cost_price')->unique()->count() === 1 ? $periods->first()->cost_price : null,
            'biayaSebelumnya' => (int) $expensesByPeriod->get(0, collect())->sum('amount'),
        ]);
    }

    /**
     * Carry-over DO per bulan: DO bulan lalu yang dibayar di bulan ini, dan DO bulan ini
     * yang dibayar (atau masih harus dibayar) di bulan berikutnya.
     * DO bertanda "Carry-over" mewakili hutang bulan sebelumnya.
     */
    private function buildCarryOverRows(Collection $periods, Collection $harusBayar): Collection
    {
        $urut  = $periods->sortBy(fn ($p) => $p->year * 12 + $p->month)->values();
        $posisi = $urut->pluck('id')->flip();
        $asal  = function (DeliveryOrder $do) use ($posisi) {
            $i = $posisi[$do->period_id];

            return str_contains($do->notes ?? '', 'Carry-over') ? max(0, $i - 1) : $i;
        };

        $bayarLalu = $dibayarNanti = $belum = array_fill(0, $urut->count(), 0);

        foreach (DeliveryOrder::with('transfers')->get() as $do) {
            foreach ($do->transfers as $transfer) {
                $bayar = $posisi[$transfer->period_id];
                if ($bayar > $asal($do)) {
                    $bayarLalu[$bayar] += $transfer->pivot->amount_allocated;
                    $dibayarNanti[$asal($do)] += $transfer->pivot->amount_allocated;
                }
            }
        }

        foreach ($harusBayar as $do) {
            $belum[$asal($do)] += $do->remainingAmount();
        }

        return $urut->map(fn ($p, $i) => [
            'label'        => $p->label,
            'bayarLalu'    => $bayarLalu[$i],
            'dibayarNanti' => $dibayarNanti[$i],
            'belum'        => $belum[$i],
            // Bulan terakhir masih berjalan, selisihnya belum bisa dihitung
            'selisih'      => $i === $urut->count() - 1 ? null : $dibayarNanti[$i] + $belum[$i] - $bayarLalu[$i],
        ])->reverse()->values();
    }

    // ══════════════════════════════════════════════════════════════
    // 📝 CRUD DISTRIBUSI
    // ══════════════════════════════════════════════════════════════

    public function create(Request $request)
    {
        $period    = Period::resolve($request->period_id);
        $couriers  = Courier::where('is_active', true)->get();
        $customerOptions = $this->customerOptions($period);

        return view('distributions.create', compact('period', 'couriers', 'customerOptions'));
    }

    /** Daftar pelanggan terbaru untuk pilihan di form (JSON). */
    public function customers(Request $request)
    {
        return response()->json($this->customerOptions(Period::resolve($request->period_id)));
    }

    /** Daftarkan pelanggan baru langsung dari form distribusi (JSON). */
    public function storeCustomer(Request $request)
    {
        $name = Str::squish($request->validate(['name' => 'required|string|max:100'])['name']);
        $period = Period::resolve($request->period_id);

        $customer = DB::transaction(function () use ($name) {
            Customer::rejectDuplicateName($name);

            return Customer::create(['name' => Str::ucwords($name), 'type' => 'regular', 'is_active' => true]);
        });

        return response()->json($this->customerOption($customer, $period), 201);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'period_id'      => 'required|exists:periods,id',
            'courier_id'     => 'required|exists:couriers,id',
            'customer_id'    => 'required|exists:customers,id',
            'dist_date'      => Period::dateRules($request->period_id),
            'qty'            => 'required|integer|min:1|max:' . self::MAX_QTY,
            'price_per_unit' => 'required|integer|min:0|max:25000',
            'payment_status' => 'required|in:paid,deferred,partial',
            'paid_amount'    => 'nullable|integer|min:0|max:' . self::MAX_AMOUNT,
            'notes'          => 'nullable|string|max:1000',
        ]);

        $this->guardClosedPeriod($data['period_id']);

        $data['paid_amount'] = $this->resolvePaidAmount(
            $data['payment_status'], $data['qty'], $data['price_per_unit'], $data['paid_amount'] ?? 0
        );

        DB::transaction(fn () => Distribution::create($data));

        return redirect()
            ->route('distributions.index', ['period_id' => $data['period_id']])
            ->with('success', 'Distribusi berhasil disimpan.');
    }

    public function bulkStore(Request $request)
    {
        $data = $request->validate([
            'period_id'             => 'required|exists:periods,id',
            'courier_id'            => 'required|exists:couriers,id',
            'dist_date'             => Period::dateRules($request->period_id),
            'rows'                  => 'required|array|min:1',
            'rows.*.customer_id'    => 'required|exists:customers,id',
            'rows.*.qty'            => 'required|integer|min:1|max:' . self::MAX_QTY,
            'rows.*.price_per_unit' => 'required|integer|min:10000|max:25000',
            'rows.*.payment_status' => 'required|in:paid,deferred,partial',
            'rows.*.paid_amount'    => 'nullable|integer|min:0|max:' . self::MAX_AMOUNT,
        ]);

        $this->guardClosedPeriod($data['period_id']);

        DB::transaction(function () use ($data) {
            foreach ($data['rows'] as $row) {
                Distribution::create([
                    'period_id'      => $data['period_id'],
                    'courier_id'     => $data['courier_id'],
                    'customer_id'    => $row['customer_id'],
                    'dist_date'      => $data['dist_date'],
                    'qty'            => $row['qty'],
                    'price_per_unit' => $row['price_per_unit'],
                    'payment_status' => $row['payment_status'],
                    'paid_amount'    => $this->resolvePaidAmount(
                        $row['payment_status'], $row['qty'], $row['price_per_unit'], $row['paid_amount'] ?? 0
                    ),
                    'notes'          => $row['notes'] ?? null,
                ]);
            }
        });

        return redirect()
            ->route('distributions.index', ['period_id' => $data['period_id']])
            ->with('success', 'Distribusi harian berhasil disimpan.');
    }

    public function edit(Distribution $distribution)
    {
        // Pelanggan dan kurir distribusi ini harus tetap ada di pilihan walau sudah nonaktif
        $couriers  = Courier::where('is_active', true)->orWhere('id', $distribution->courier_id)->get();

        $period = $distribution->period;
        $customerOptions = $this->customerOptions($period, $distribution->customer_id);

        return view('distributions.edit', compact('distribution', 'period', 'couriers', 'customerOptions'));
    }

    /** Pelanggan aktif (dan $includeId walau nonaktif) beserta harga awalnya. */
    private function customerOptions(Period $period, ?int $includeId = null): Collection
    {
        return Customer::where('is_active', true)
            ->when($includeId, fn ($q) => $q->orWhere('id', $includeId))
            ->orderBy('name')->get()
            ->map(fn ($c) => $this->customerOption($c, $period));
    }

    private function customerOption(Customer $customer, Period $period): array
    {
        return [
            'id'       => $customer->id,
            'name'     => $customer->name,
            'contract' => $customer->type === 'contract',
            'price'    => $customer->defaultPrice($period),
            'inactive' => ! $customer->is_active,
        ];
    }

    public function update(Request $request, Distribution $distribution)
    {
        $data = $request->validate([
            'courier_id'     => 'required|exists:couriers,id',
            'customer_id'    => 'required|exists:customers,id',
            'dist_date'      => Period::dateRules($distribution->period_id),
            'qty'            => 'required|integer|min:1|max:' . self::MAX_QTY,
            'price_per_unit' => 'required|integer|min:0|max:25000',
            'payment_status' => 'required|in:paid,deferred,partial',
            'paid_amount'    => 'nullable|integer|min:0|max:' . self::MAX_AMOUNT,
            'notes'          => 'nullable|string|max:1000',
        ]);

        $data['paid_amount'] = $this->resolvePaidAmount(
            $data['payment_status'], $data['qty'], $data['price_per_unit'], $data['paid_amount'] ?? 0
        );

        // Kelebihan bayar adalah pelunasan utang lama, jangan hilang saat catatan Lunas diedit
        if ($data['payment_status'] === 'paid') {
            $data['paid_amount'] += max(0, $distribution->paid_amount - $distribution->totalValue());
        }

        DB::transaction(fn () => $distribution->update($data));

        return redirect()
            ->route('distributions.index', ['period_id' => $distribution->period_id])
            ->with('success', 'Distribusi diupdate.');
    }

    public function destroy(Distribution $distribution)
    {
        $periodId = $distribution->period_id;
        DB::transaction(fn () => $distribution->delete());

        return redirect()
            ->route('distributions.index', ['period_id' => $periodId])
            ->with('success', 'Distribusi dihapus.');
    }

    public function recordPayment(Request $request, Distribution $distribution)
    {
        $request->validate(['paid_amount' => 'required|integer|min:1']);

        DB::transaction(function () use ($request, $distribution) {
            // Kunci dulu supaya dua pembayaran bersamaan tidak saling menimpa
            $distribution = Distribution::lockForUpdate()->findOrFail($distribution->id);
            $sisa = $distribution->remainingAmount();

            if ($request->paid_amount > $sisa) {
                throw ValidationException::withMessages([
                    'paid_amount' => 'Nominal melebihi sisa tagihan Rp ' . number_format($sisa, 0, ',', '.') . '.',
                ]);
            }

            $distribution->update([
                'paid_amount'    => $distribution->paid_amount + $request->paid_amount,
                'payment_status' => (int) $request->paid_amount === $sisa ? 'paid' : 'partial',
            ]);
        });

        return back()->with('success', 'Setoran dicatat.');
    }

    // ══════════════════════════════════════════════════════════════
    // 📊 DATA BUILDERS (dipakai index() & compare())
    // ══════════════════════════════════════════════════════════════

    /**
     * Bangun grid: customer_id → day → akumulasi distribusi.
     *
     * @return array<int, array<int, array{qty:int, total_value:int, paid_amount:int, payment_status:string, ids:int[]}>>
     */
    private function buildGrid(Collection $distributions): array
    {
        $grid = [];

        foreach ($distributions as $d) {
            $day = $d->dist_date->day;
            $cid = $d->customer_id;

            if (! isset($grid[$cid][$day])) {
                $grid[$cid][$day] = [
                    'qty'            => 0,
                    'total_value'    => 0,
                    'paid_amount'    => 0,
                    'payment_status' => $d->payment_status,
                    'ids'            => [],
                ];
            }

            $grid[$cid][$day]['qty']         += $d->qty;
            $grid[$cid][$day]['total_value'] += $d->qty * $d->price_per_unit;
            $grid[$cid][$day]['paid_amount'] += $d->paid_amount;
            $grid[$cid][$day]['ids'][]        = $d->id;

            if ($d->payment_status !== 'paid') {
                $grid[$cid][$day]['payment_status'] = $d->payment_status;
            }
        }

        return $grid;
    }

    /**
     * Hitung total qty / nilai / bayar per customer.
     *
     * @return array<int, array{qty:int, total_value:int, paid:int}>
     */
    private function buildCustomerTotals(Collection $customers, Collection $distributions, int $costPrice): array
    {
        $grouped = $distributions->groupBy('customer_id');
        $totals  = [];

        foreach ($customers as $c) {
            $rows        = $grouped->get($c->id, collect());
            $qty         = $rows->sum('qty');
            $total_value = $rows->sum(fn ($d) => $d->qty * $d->price_per_unit);
            $base_cost   = $qty * $costPrice;

            $totals[$c->id] = [
                'qty'         => $qty,
                'total_value' => $total_value,
                'paid'        => $rows->sum('paid_amount'),
                'base_cost'   => $base_cost,
                'margin'      => $total_value - $base_cost,
            ];
        }

        return $totals;
    }

    /**
     * Data harian untuk chart bar utama.
     * Hanya hari dengan qty > 0 yang dimasukkan.
     *
     * @return array{labels:int[], qty:int[], val:int[], paid:int[]}
     */
    private function buildDailyChartData(array $grid, int $daysInMonth): array
    {
        $dailyQty  = array_fill(1, $daysInMonth, 0);
        $dailyVal  = array_fill(1, $daysInMonth, 0);
        $dailyPaid = array_fill(1, $daysInMonth, 0);

        foreach ($grid as $days) {
            foreach ($days as $day => $cell) {
                $dailyQty[$day]  += $cell['qty'];
                $dailyVal[$day]  += $cell['total_value'];
                $dailyPaid[$day] += $cell['paid_amount'];
            }
        }

        $labels = $qty = $val = $paid = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            if ($dailyQty[$d] > 0) {
                $labels[] = $d;
                $qty[]    = $dailyQty[$d];
                $val[]    = $dailyVal[$d];
                $paid[]   = $dailyPaid[$d];
            }
        }

        return compact('labels', 'qty', 'val', 'paid');
    }

    /**
     * Rincian per-hari untuk SELURUH rentang bulan (termasuk hari kosong),
     * dipakai Blade untuk baris "Avg Harga/Tab per hari" dan "Selisih (Piutang) per hari".
     *
     * @return array<int, array{qty:int, val:int, paid:int, avgHarga:int, selisih:int}>
     */
    private function buildFullDailyBreakdown(array $grid, int $daysInMonth, int $costPrice): array
    {
        $dailyQty  = array_fill(1, $daysInMonth, 0);
        $dailyVal  = array_fill(1, $daysInMonth, 0);
        $dailyPaid = array_fill(1, $daysInMonth, 0);

        foreach ($grid as $days) {
            foreach ($days as $day => $cell) {
                $dailyQty[$day]  += $cell['qty'];
                $dailyVal[$day]  += $cell['total_value'];
                $dailyPaid[$day] += $cell['paid_amount'];
            }
        }

        $result = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $qty  = $dailyQty[$d];
            $val  = $dailyVal[$d];
            $paid = $dailyPaid[$d];

            $result[$d] = [
                'qty'      => $qty,
                'val'      => $val,                              // penjualan hari itu (Rp)
                'paid'     => $paid,
                'hpp'      => $qty * $costPrice,            // harga modal periode ini
                'margin'   => $val - ($qty * $costPrice), // margin setelah HPP
                'avgHarga' => $qty > 0 ? round($val / $qty) : 0,
                'selisih'  => $val - $paid,
            ];
        }

        return $result;
    }

    /**
     * Ringkasan KPI + indikator + ranking piutang.
     *
     * @param array{qty:int[], val:int[], paid:int[], labels:int[]} $chartData
     */
    private function buildSummaryData(array $customerTotals, array $chartData, int $daysInMonth): array
    {
        $allQty      = array_sum(array_column($customerTotals, 'qty'));
        $allVal      = array_sum(array_column($customerTotals, 'total_value'));
        $allPaid     = array_sum(array_column($customerTotals, 'paid'));
        $allBaseCost = array_sum(array_column($customerTotals, 'base_cost'));
        $allMargin   = array_sum(array_column($customerTotals, 'margin'));
        $piutang     = $allVal - $allPaid;
        $activeDays  = count(array_filter($chartData['qty']));

        $hariLabels = $hariNilai = $hariKas = $hariPiutang = $hariQty = $hariHarga = [];
        foreach ($chartData['labels'] as $i => $d) {
            $q = $chartData['qty'][$i];
            $v = $chartData['val'][$i];
            $p = $chartData['paid'][$i];
            $hariLabels[]  = $d;
            $hariNilai[]   = $v;
            $hariKas[]     = $p;
            $hariPiutang[] = $v - $p;
            $hariQty[]     = $q;
            $hariHarga[]   = $q > 0 ? round($v / $q) : 0;
        }

        $avgTabHar  = $activeDays > 0 ? round($allQty / $activeDays, 1) : 0;
        $avgHargaC  = $allQty > 0 ? round($allVal / $allQty) : 0;
        $rasioLunas = $allVal > 0 ? ($allPaid / $allVal * 100) : 0;
        $avgNilaiH  = $activeDays > 0 ? round($allVal / $activeDays) : 0;
        $avgKasH    = $activeDays > 0 ? round($allPaid / $activeDays) : 0;

        $hargaMin     = count($hariHarga) ? min($hariHarga) : 0;
        $hargaMax     = count($hariHarga) ? max($hariHarga) : 0;
        $variasiHarga = $hargaMin > 0 ? round(($hargaMax - $hargaMin) / $hargaMin * 100, 1) : 0;
        $rasioAktif   = round($activeDays / 26 * 100);

        return [
            'allQty'       => $allQty,
            'allVal'       => $allVal,
            'allPaid'      => $allPaid,
            'allBaseCost'  => $allBaseCost,
            'allMargin'    => $allMargin,
            'piutang'      => $piutang,
            'activeDays'   => $activeDays,
            'avgTabHar'    => $avgTabHar,
            'avgHargaC'    => $avgHargaC,
            'avgNilaiH'    => $avgNilaiH,
            'avgKasH'      => $avgKasH,
            'hariLabels'   => $hariLabels,
            'hariNilai'    => $hariNilai,
            'hariKas'      => $hariKas,
            'hariPiutang'  => $hariPiutang,
            'hariQty'      => $hariQty,
            'hariHarga'    => $hariHarga,
            'rasioLunas'   => $rasioLunas,
            'rasioAktif'   => $rasioAktif,
            'variasiHarga' => $variasiHarga,
            'hargaMin'     => $hargaMin,
            'hargaMax'     => $hargaMax,
        ];
    }

    /** Throw jika periode sudah ditutup. */
    private function guardClosedPeriod(int $periodId): void
    {
        $period = Period::findOrFail($periodId);
        abort_if($period->status === 'closed', 403, 'Periode sudah ditutup.');
    }

    /** Hitung paid_amount berdasarkan status pembayaran. */
    private function resolvePaidAmount(string $status, int $qty, int $price, int $partial): int
    {
        return $status === 'paid' ? $qty * $price : $partial;
    }

    /** Total DO qty bulan ini (bukan carry-over). */
    private function getTotalDoQty(Period $period): int
    {
        return (int) DeliveryOrder::where('period_id', $period->id)
            ->where(fn ($q) => $q->whereNull('notes')->orWhere('notes', 'not like', '%Carry-over%'))
            ->sum('qty');
    }
}
