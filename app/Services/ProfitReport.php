<?php

namespace App\Services;

use App\Models\CourierDeposit;
use App\Models\DailyExpense;
use App\Models\Period;
use App\Models\Saving;
use Illuminate\Support\Collection;

/** Untung/rugi per periode; dipakai Analisis Periode dan Dashboard. */
class ProfitReport
{
    /** Pengeluaran pribadi: ditampilkan terpisah, tidak dihitung sebagai kerugian usaha */
    public const PRIBADI = ['rumah', 'tabungan'];

    /** Yang dibayar tanggal 1–10 adalah biaya bulan kerja sebelumnya */
    private const DIBAYAR_BELAKANGAN = ['gaji_kurir', 'ruko', 'kontrak_pangkalan'];

    /**
     * Pengeluaran dikelompokkan per periode kerjanya. $periods harus semua periode.
     *
     * @return Collection<int, Collection<int, DailyExpense>>
     */
    public function expensesByPeriod(Collection $periods): Collection
    {
        $periodByMonth = $periods->keyBy(fn ($p) => sprintf('%04d-%02d', $p->year, $p->month));

        return DailyExpense::all()->groupBy(function ($e) use ($periodByMonth) {
            if (! in_array($e->category, self::DIBAYAR_BELAKANGAN) || $e->expense_date->day > 10) {
                return $e->period_id;
            }

            // 0 = bulan kerjanya belum punya periode (sebelum pencatatan dimulai)
            return $periodByMonth->get($e->expense_date->copy()->subMonthNoOverflow()->format('Y-m'))?->id ?? 0;
        });
    }

    /** @param  Collection<int, DailyExpense>  $expenses  bagian periode ini dari expensesByPeriod() */
    public function row(Period $period, Collection $expenses): array
    {
        $dists = $period->distributions()->with('customer')->get()->each->setRelation('period', $period);

        $kategori = $expenses->groupBy('category')->map(fn ($r) => (int) $r->sum('amount'));
        $adminFee = (int) CourierDeposit::where('period_id', $period->id)->sum('admin_fee');
        if ($adminFee > 0) {
            $kategori['admin_tf'] = $adminFee;
        }

        // Pemakaian rumah tidak pernah ditagih: dianggap lunas, dicatat sebagai diambil pribadi
        $belumRumah = (int) $dists->filter(fn ($d) => $d->customer?->name === 'Rumah')->sum(fn ($d) => $d->remainingAmount());
        // Sampai Agustus 2026 piutang Sukmedi dipotong dari bayaran kontraknya, jadi itu biaya kontrak
        // Nilai bersih: sebagian baris kelebihan bayar karena sekalian mencicil piutang sebelumnya
        $sukmedi = $dists->filter->paidByContract();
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
        $pribadi    = (int) $kategori->only(self::PRIBADI)->sum();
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
            'piutang'    => (int) $dists->filter->isBillable()->sum(fn ($d) => $d->remainingAmount()),
            'kategori'   => $kategori,
            'belumGaji'  => $qty > 0 && ! $kategori->has('gaji_kurir'),
        ];
    }
}
