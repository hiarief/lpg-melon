<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CourierDeposit;
use App\Models\DailyExpense;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Distribution;
use App\Models\DistributionPrediction;
use App\Models\Period;
use App\Models\Saving;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DistributionController extends Controller
{
    const BASE_PRICE     = 16000;
    const HPP_PER_TABUNG = 16_000;

    // ══════════════════════════════════════════════════════════════
    // 📄 HALAMAN UTAMA
    // ══════════════════════════════════════════════════════════════

    public function index(Request $request)
    {
        $period  = Period::findOrFail($request->period_id ?? Period::current()?->id);
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();

        $distributions = Distribution::with(['customer', 'courier'])
            ->where('period_id', $period->id)
            ->orderBy('dist_date')
            ->orderBy('customer_id')
            ->get();

        $customers   = Customer::where('is_active', true)->orderBy('name')->get();
        $couriers    = Courier::where('is_active', true)->get();
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $period->month, $period->year);
        $totalDoQty  = $this->getTotalDoQty($period);

        $grid           = $this->buildGrid($distributions);
        $customerTotals = $this->buildCustomerTotals($customers, $distributions);

        $chartData      = $this->buildDailyChartData($grid, $daysInMonth);
        $summaryData    = $this->buildSummaryData($customerTotals, $chartData, $daysInMonth);
        $projectionData = $this->buildProjectionData($chartData['qty'], $chartData['labels'], $daysInMonth);

        $dailyFull = $this->buildFullDailyBreakdown($grid, $daysInMonth);

        // ── Prediksi: baca snapshot yang sudah dikunci, bukan hitung ulang ──
        $predictionRows = DistributionPrediction::with('customer')
            ->where('target_period_id', $period->id)
            ->get();

        [$predictionGrid, $predictionSummary] = $this->mapPredictionRows($predictionRows);

        $generatedAt            = $predictionRows->first()?->generated_at;
        $nextPeriod              = $this->findNextPeriod($period);
        $predictedByCustomerIds  = array_unique($predictionRows->pluck('customer_id')->all());
        $comparisonData          = $this->buildPredictionComparison($predictionRows, $customers, $customerTotals);
        $comparisonTotals        = $this->buildComparisonTotals($comparisonData);
        $uncoveredCustomers      = $this->buildUncoveredCustomers($distributions, $customers, $predictedByCustomerIds);

        return view('distributions.index', compact(
            'period', 'periods', 'distributions',
            'customers', 'couriers', 'daysInMonth',
            'grid', 'customerTotals', 'totalDoQty',
            'chartData', 'summaryData', 'projectionData',
            'dailyFull',
            'predictionGrid', 'predictionSummary', 'generatedAt',
            'comparisonData', 'nextPeriod', 'comparisonTotals',
            'uncoveredCustomers', 'predictedByCustomerIds',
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
            $modal      = $qty * self::HPP_PER_TABUNG;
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
            'hpp'             => self::HPP_PER_TABUNG,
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
        $period    = Period::findOrFail($request->period_id ?? Period::current()?->id);
        $customers = Customer::where('is_active', true)->orderBy('name')->get();
        $couriers  = Courier::where('is_active', true)->get();

        return view('distributions.create', compact('period', 'customers', 'couriers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'period_id'      => 'required|exists:periods,id',
            'courier_id'     => 'required|exists:couriers,id',
            'customer_id'    => 'required|exists:customers,id',
            'dist_date'      => 'required|date',
            'qty'            => 'required|integer|min:1',
            'price_per_unit' => 'required|integer|min:0|max:25000',
            'payment_status' => 'required|in:paid,deferred,partial',
            'paid_amount'    => 'nullable|integer|min:0',
            'notes'          => 'nullable|string',
        ]);

        $this->guardClosedPeriod($data['period_id']);

        $data['paid_amount'] = $this->resolvePaidAmount(
            $data['payment_status'], $data['qty'], $data['price_per_unit'], $data['paid_amount'] ?? 0
        );

        Distribution::create($data);

        return redirect()
            ->route('distributions.index', ['period_id' => $data['period_id']])
            ->with('success', 'Distribusi berhasil disimpan.');
    }

    public function bulkStore(Request $request)
    {
        $data = $request->validate([
            'period_id'             => 'required|exists:periods,id',
            'courier_id'            => 'required|exists:couriers,id',
            'dist_date'             => 'required|date',
            'rows'                  => 'required|array|min:1',
            'rows.*.customer_id'    => 'required|exists:customers,id',
            'rows.*.qty'            => 'required|integer|min:1',
            'rows.*.price_per_unit' => 'required|integer|min:10000',
            'rows.*.payment_status' => 'required|in:paid,deferred,partial',
            'rows.*.paid_amount'    => 'nullable|integer|min:0',
        ]);

        $this->guardClosedPeriod($data['period_id']);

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

        return redirect()
            ->route('distributions.index', ['period_id' => $data['period_id']])
            ->with('success', 'Distribusi harian berhasil disimpan.');
    }

    public function edit(Distribution $distribution)
    {
        $customers = Customer::where('is_active', true)->orderBy('name')->get();
        $couriers  = Courier::where('is_active', true)->get();

        return view('distributions.edit', compact('distribution', 'customers', 'couriers'));
    }

    public function update(Request $request, Distribution $distribution)
    {
        $data = $request->validate([
            'dist_date'      => 'required|date',
            'qty'            => 'required|integer|min:1',
            'price_per_unit' => 'required|integer|min:0',
            'payment_status' => 'required|in:paid,deferred,partial',
            'paid_amount'    => 'nullable|integer|min:0',
            'notes'          => 'nullable|string',
        ]);

        $data['paid_amount'] = $this->resolvePaidAmount(
            $data['payment_status'], $data['qty'], $data['price_per_unit'], $data['paid_amount'] ?? 0
        );

        $distribution->update($data);

        return redirect()
            ->route('distributions.index', ['period_id' => $distribution->period_id])
            ->with('success', 'Distribusi diupdate.');
    }

    public function destroy(Distribution $distribution)
    {
        $periodId = $distribution->period_id;
        $distribution->delete();

        return redirect()
            ->route('distributions.index', ['period_id' => $periodId])
            ->with('success', 'Distribusi dihapus.');
    }

    public function recordPayment(Request $request, Distribution $distribution)
    {
        $request->validate(['paid_amount' => 'required|integer|min:1']);

        $total   = $distribution->qty * $distribution->price_per_unit;
        $newPaid = min($distribution->paid_amount + $request->paid_amount, $total);
        $status  = $newPaid >= $total ? 'paid' : 'partial';

        $distribution->update(['paid_amount' => $newPaid, 'payment_status' => $status]);

        return back()->with('success', 'Setoran dicatat.');
    }

    // ══════════════════════════════════════════════════════════════
    // 🔮 PREDIKSI KEBUTUHAN KIRIM (snapshot terkunci per periode)
    // ══════════════════════════════════════════════════════════════

    /**
     * Generate & simpan snapshot prediksi untuk periode target,
     * berdasarkan history sampai akhir periode sumber.
     * Dipanggil manual lewat tombol "Generate Prediksi".
     */
    public function generatePrediction(Request $request)
    {
        $sourcePeriod = Period::findOrFail($request->source_period_id);
        $targetPeriod = Period::findOrFail($request->target_period_id);

        $anchor       = Carbon::create($sourcePeriod->year, $sourcePeriod->month, 1)->endOfMonth();
        $historyStart = $anchor->copy()->subMonths(3);

        $customers = Customer::where('is_active', true)->get();

        $historyByCustomer = Distribution::whereIn('customer_id', $customers->pluck('id'))
            ->where('dist_date', '>=', $historyStart)
            ->where('dist_date', '<=', $anchor)
            ->orderBy('dist_date')
            ->get()
            ->groupBy('customer_id');

        $periodStart = Carbon::create($targetPeriod->year, $targetPeriod->month, 1);
        $periodEnd   = $periodStart->copy()->endOfMonth();

        // Hapus snapshot lama untuk kombinasi source+target ini (regenerate = overwrite)
        DistributionPrediction::where('target_period_id', $targetPeriod->id)
            ->where('source_period_id', $sourcePeriod->id)
            ->delete();

        $now  = now();
        $rows = [];

        foreach ($customers as $c) {
            $hist = $historyByCustomer->get($c->id, collect());
            if ($hist->count() < 2) continue;

            $dates     = $hist->pluck('dist_date')->values();
            $intervals = [];
            for ($i = 1; $i < $dates->count(); $i++) {
                $intervals[] = $dates[$i - 1]->diffInDays($dates[$i]);
            }
            $intervals = array_values(array_filter($intervals, fn ($v) => $v > 0));
            if (empty($intervals)) continue;

            $avgInterval = round(array_sum($intervals) / count($intervals), 1);
            $stdInterval = $this->stdDevSimple($intervals);
            $avgQty      = round($hist->avg('qty'));
            $lastDate    = $dates->last();

            $cv         = $avgInterval > 0 ? $stdInterval / $avgInterval : 1;
            $confidence = $cv <= 0.3 ? 'high' : ($cv <= 0.6 ? 'medium' : 'low');

            $cursor = $lastDate->copy();
            for ($i = 0; $i < 24; $i++) {
                $cursor = $cursor->copy()->addDays((int) round($avgInterval));
                if ($cursor->gt($periodEnd)) break;
                if ($cursor->gte($periodStart)) {
                    $rows[] = [
                        'customer_id'      => $c->id,
                        'source_period_id' => $sourcePeriod->id,
                        'target_period_id' => $targetPeriod->id,
                        'predicted_day'    => $cursor->day,
                        'predicted_date'   => $cursor->toDateString(),
                        'predicted_qty'    => $avgQty,
                        'avg_interval'     => $avgInterval,
                        'confidence'       => $confidence,
                        'generated_at'     => $now,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ];
                }
            }
        }

        if ($rows) DistributionPrediction::insert($rows);

        return back()->with('success',
            "Prediksi untuk periode {$targetPeriod->month}/{$targetPeriod->year} berhasil digenerate (" . count($rows) . " baris) berdasarkan data s/d " . $anchor->format('d M Y') . "."
        );
    }

    /** Ubah baris DistributionPrediction jadi grid & summary siap tampil. */
    private function mapPredictionRows($predictionRows): array
    {
        $predictionGrid    = [];
        $predictionSummary = [];
        $today             = Carbon::today();

        foreach ($predictionRows->groupBy('customer_id') as $cid => $rows) {
            foreach ($rows as $r) {
                $predictionGrid[$cid][$r->predicted_day] = [
                    'qty'        => $r->predicted_qty,
                    'confidence' => $r->confidence,
                ];
            }

            $first     = $rows->first();
            $next      = $rows->firstWhere('predicted_date', '>=', $today) ?? $rows->last();
            $daysUntil = $today->diffInDays($next->predicted_date, false);

            $predictionSummary[$cid] = [
                'avgInterval'   => $first->avg_interval,
                'avgQty'        => round($rows->avg('predicted_qty')),
                'nextPredicted' => $next->predicted_date,
                'daysUntil'     => $daysUntil,
                'status'        => $daysUntil < 0 ? 'overdue' : ($daysUntil == 0 ? 'today' : ($daysUntil <= 2 ? 'soon' : 'normal')),
                'confidence'    => $first->confidence,
            ];
        }

        return [$predictionGrid, $predictionSummary];
    }

    /**
     * Cari record Period untuk bulan setelah $period (dipakai sbg target generate).
     * Return null kalau periode bulan depan belum dibuat di tabel periods.
     */
    private function findNextPeriod(Period $period): ?Period
    {
        $next = Carbon::create($period->year, $period->month, 1)->addMonthNoOverflow();

        return Period::where('year', $next->year)->where('month', $next->month)->first();
    }

    /** Bandingkan total prediksi vs realisasi per customer (level periode, bukan per-hari). */
    private function buildPredictionComparison($predictionRows, $customers, array $customerTotals): array
    {
        $predictedByCustomer = [];
        foreach ($predictionRows as $r) {
            $predictedByCustomer[$r->customer_id] = ($predictedByCustomer[$r->customer_id] ?? 0) + $r->predicted_qty;
        }

        $out = [];
        foreach ($predictedByCustomer as $cid => $predictedQty) {
            $customer = $customers->firstWhere('id', $cid);
            if (!$customer) continue;

            $actualQty = $customerTotals[$cid]['qty'] ?? 0;
            $selisih   = $actualQty - $predictedQty;
            $akurasi   = $actualQty > 0
                ? max(0, 100 - (abs($selisih) / $actualQty * 100))
                : ($predictedQty > 0 ? 0 : null);

            $out[] = [
                'customer'  => $customer->name,
                'predicted' => $predictedQty,
                'actual'    => $actualQty,
                'selisih'   => $selisih,
                'akurasi'   => $akurasi,
                'terkirim'  => $actualQty > 0,
            ];
        }

        return $out;
    }

    /** Total prediksi/realisasi/selisih/akurasi seluruh customer dalam tabel comparison. */
    private function buildComparisonTotals(array $comparisonData): array
    {
        $totalPredicted = array_sum(array_column($comparisonData, 'predicted'));
        $totalActual    = array_sum(array_column($comparisonData, 'actual'));
        $totalSelisih   = $totalActual - $totalPredicted;

        $akurasi = $totalActual > 0
            ? max(0, 100 - (abs($totalSelisih) / $totalActual * 100))
            : ($totalPredicted > 0 ? 0 : null);

        return [
            'predicted' => $totalPredicted,
            'actual'    => $totalActual,
            'selisih'   => $totalSelisih,
            'akurasi'   => $akurasi,
        ];
    }

    /**
     * Customer yang punya realisasi bulan ini tapi tidak tercover tabel comparison —
     * baik karena nonaktif maupun tidak lolos syarat minimal histori untuk diprediksi.
     */
    private function buildUncoveredCustomers($distributions, $customers, array $predictedByCustomerIds): array
    {
        $qtyByCustomerId = $distributions->groupBy('customer_id')
            ->map(fn ($rows) => $rows->sum('qty'));

        $activeIds = $customers->pluck('id');

        $notActiveButHasQty = $qtyByCustomerId
            ->filter(fn ($qty, $cid) => !$activeIds->contains($cid))
            ->map(fn ($qty, $cid) => [
                'name'   => $distributions->firstWhere('customer_id', $cid)?->customer?->name ?? "ID {$cid}",
                'qty'    => $qty,
                'reason' => 'nonaktif',
            ])->values();

        $activeNoPrediction = $customers
            ->filter(fn ($c) => ($qtyByCustomerId[$c->id] ?? 0) > 0 && !in_array($c->id, $predictedByCustomerIds))
            ->map(fn ($c) => [
                'name'   => $c->name,
                'qty'    => $qtyByCustomerId[$c->id] ?? 0,
                'reason' => 'histori < 2x transaksi dlm 3 bulan (tidak lolos syarat prediksi)',
            ])->values();

        return $notActiveButHasQty->merge($activeNoPrediction)->sortByDesc('qty')->values()->all();
    }

    private function stdDevSimple(array $arr): float
    {
        $n = count($arr);
        if ($n < 2) return 0.0;

        $mean     = array_sum($arr) / $n;
        $variance = array_sum(array_map(fn ($x) => ($x - $mean) ** 2, $arr)) / $n;

        return sqrt($variance);
    }

    /**
     * ⚠️ TIDAK DIPAKAI LAGI oleh index() — digantikan snapshot (generatePrediction +
     * mapPredictionRows) supaya angka prediksi tidak berubah-ubah tiap halaman dibuka.
     * Dibiarkan di sini untuk referensi; aman dihapus kalau sudah yakin tidak
     * dipanggil dari tempat lain (mis. command/scheduler lama).
     *
     * @return array{0: array, 1: array} [$predictionGrid, $predictionSummary]
     */
    private function buildPredictionData($customers, int $daysInMonth, Period $period): array
    {
        $today        = Carbon::today();
        $historyStart = $today->copy()->subMonths(3);

        $historyByCustomer = Distribution::whereIn('customer_id', $customers->pluck('id'))
            ->where('dist_date', '>=', $historyStart)
            ->orderBy('dist_date')
            ->get()
            ->groupBy('customer_id');

        $predictionGrid    = [];
        $predictionSummary = [];

        $periodStart = Carbon::create($period->year, $period->month, 1);
        $periodEnd   = $periodStart->copy()->endOfMonth();

        foreach ($customers as $c) {
            $hist = $historyByCustomer->get($c->id, collect());

            if ($hist->count() < 2) {
                $predictionSummary[$c->id] = [
                    'avgInterval'   => null,
                    'avgQty'        => $hist->count() ? round($hist->avg('qty')) : 0,
                    'lastDate'      => $hist->last()?->dist_date,
                    'nextPredicted' => null,
                    'daysUntil'     => null,
                    'status'        => 'data_kurang',
                    'confidence'    => 'low',
                ];
                continue;
            }

            $dates = $hist->pluck('dist_date')->values();

            $intervals = [];
            for ($i = 1; $i < $dates->count(); $i++) {
                $intervals[] = $dates[$i - 1]->diffInDays($dates[$i]);
            }
            $intervals = array_values(array_filter($intervals, fn ($v) => $v > 0));
            if (empty($intervals)) {
                $predictionSummary[$c->id] = [
                    'avgInterval' => null, 'avgQty' => round($hist->avg('qty')),
                    'lastDate' => $dates->last(), 'nextPredicted' => null,
                    'daysUntil' => null, 'status' => 'data_kurang', 'confidence' => 'low',
                ];
                continue;
            }

            $avgInterval = round(array_sum($intervals) / count($intervals), 1);
            $stdInterval = $this->stdDevSimple($intervals);
            $avgQty      = round($hist->avg('qty'));
            $lastDate    = $dates->last();

            $cv         = $avgInterval > 0 ? $stdInterval / $avgInterval : 1;
            $confidence = $cv <= 0.3 ? 'high' : ($cv <= 0.6 ? 'medium' : 'low');

            $predictedDays = [];
            $cursor        = $lastDate->copy();
            for ($i = 0; $i < 24; $i++) {
                $cursor = $cursor->copy()->addDays((int) round($avgInterval));
                if ($cursor->gt($periodEnd)) break;
                if ($cursor->gte($periodStart)) {
                    $predictedDays[] = $cursor->day;
                }
            }

            foreach ($predictedDays as $day) {
                $predictionGrid[$c->id][$day] = [
                    'qty'        => $avgQty,
                    'confidence' => $confidence,
                ];
            }

            $nextPredicted = collect($predictedDays)
                ->map(fn ($d) => Carbon::create($period->year, $period->month, $d))
                ->first(fn ($d) => $d->gte($today));

            if (!$nextPredicted && $lastDate) {
                $nextPredicted = $lastDate->copy()->addDays((int) round($avgInterval));
            }

            $daysUntil = $nextPredicted ? $today->diffInDays($nextPredicted, false) : null;

            $status = 'normal';
            if ($daysUntil !== null) {
                $status = $daysUntil < 0 ? 'overdue' : ($daysUntil == 0 ? 'today' : ($daysUntil <= 2 ? 'soon' : 'normal'));
            }

            $predictionSummary[$c->id] = [
                'avgInterval'   => $avgInterval,
                'avgQty'        => $avgQty,
                'lastDate'      => $lastDate,
                'nextPredicted' => $nextPredicted,
                'daysUntil'     => $daysUntil,
                'status'        => $status,
                'confidence'    => $confidence,
            ];
        }

        return [$predictionGrid, $predictionSummary];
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
    private function buildCustomerTotals(Collection $customers, Collection $distributions): array
    {
        $grouped = $distributions->groupBy('customer_id');
        $totals  = [];

        foreach ($customers as $c) {
            $rows        = $grouped->get($c->id, collect());
            $qty         = $rows->sum('qty');
            $total_value = $rows->sum(fn ($d) => $d->qty * $d->price_per_unit);
            $base_cost   = $qty * self::BASE_PRICE;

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
    private function buildFullDailyBreakdown(array $grid, int $daysInMonth): array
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
                'hpp'      => $qty * self::HPP_PER_TABUNG,       // HPP Rp16.000/tabung
                'margin'   => $val - ($qty * self::HPP_PER_TABUNG), // margin setelah HPP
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

    /**
     * Data proyeksi kumulatif akhir bulan.
     *
     * @param int[] $qtyPerDay   Qty per hari aktif
     * @param int[] $dayLabels   Label hari (angka tanggal)
     */
    private function buildProjectionData(array $qtyPerDay, array $dayLabels, int $daysInMonth): array
    {
        $todayDay    = now()->day;
        $totalAktual = array_sum($qtyPerDay);
        $activeDays  = count(array_filter($qtyPerDay));

        $mean = $activeDays > 0 ? $totalAktual / $activeDays : 0;
        $std  = $activeDays > 1
            ? sqrt(array_sum(array_map(fn ($q) => ($q - $mean) ** 2, $qtyPerDay)) / $activeDays)
            : 0;

        $sisaKalender = $daysInMonth - $todayDay;
        $rasioAktif   = $todayDay > 0 ? $activeDays / $todayDay : 0;
        $estHariSisa  = max((int) round($rasioAktif * $sisaKalender), 0);

        $projTren = (int) round($totalAktual + $estHariSisa * $mean);
        $projMaks = (int) round($totalAktual + $estHariSisa * ($mean + $std));
        $projMin  = (int) round($totalAktual + $estHariSisa * max($mean - $std, 0));
        $projPct  = $projTren > 0 ? min((int) round($totalAktual / $projTren * 100), 100) : 0;

        $cumByDay = [];
        $cumRun   = 0;
        foreach ($dayLabels as $i => $d) {
            $cumRun      += $qtyPerDay[$i];
            $cumByDay[$d] = $cumRun;
        }

        $chartLabels = $chartAktual = $chartTren = $chartMin = $chartMaks = [];
        $lastCum = 0;
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $chartLabels[] = $d;
            if ($d <= $todayDay) {
                $v       = $cumByDay[$d] ?? $lastCum;
                $lastCum = $v;
                $chartAktual[] = $v;
                $chartTren[]   = $v;
                $chartMin[]    = $v;
                $chartMaks[]   = $v;
            } else {
                $ahead   = $d - $todayDay;
                $estDays = (int) round($ahead * $rasioAktif);
                $chartAktual[] = null;
                $chartTren[]   = (int) round($totalAktual + $estDays * $mean);
                $chartMin[]    = (int) round($totalAktual + $estDays * max($mean - $std, 0));
                $chartMaks[]   = (int) round($totalAktual + $estDays * ($mean + $std));
            }
        }

        return [
            'todayDay'     => $todayDay,
            'totalAktual'  => $totalAktual,
            'activeDays'   => $activeDays,
            'mean'         => round($mean, 1),
            'std'          => round($std, 1),
            'sisaKalender' => $sisaKalender,
            'estHariSisa'  => $estHariSisa,
            'projTren'     => $projTren,
            'projMaks'     => $projMaks,
            'projMin'      => $projMin,
            'projPct'      => $projPct,
            'chartLabels'  => $chartLabels,
            'chartAktual'  => $chartAktual,
            'chartTren'    => $chartTren,
            'chartMin'     => $chartMin,
            'chartMaks'    => $chartMaks,
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // 🔒 GUARDS & UTILS
    // ══════════════════════════════════════════════════════════════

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
