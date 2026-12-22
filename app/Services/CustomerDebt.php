<?php

namespace App\Services;

use App\Models\Distribution;
use Illuminate\Support\Collection;

/**
 * Utang pelanggan lintas bulan.
 *
 * Kelebihan bayar adalah cicilan utang lama, jadi hanya melunasi catatan sebelumnya (yang terlama
 * dulu). Sisanya untuk utang sebelum aplikasi dipakai, dan tidak boleh menutupi utang yang baru.
 */
class CustomerDebt
{
    /**
     * Catatan satu pelanggan yang masih harus dibayar, urut dari yang terlama.
     *
     * @param  Collection<int, Distribution>  $distributions  semua distribusi pelanggan itu
     * @return Collection<int, array{dist: Distribution, sisa: int}>
     */
    public function outstanding(Collection $distributions): Collection
    {
        $open = [];

        $days = $distributions->filter->isBillable()
            ->sortBy([['dist_date', 'asc'], ['id', 'asc']])
            ->groupBy(fn ($d) => $d->dist_date->toDateString());

        foreach ($days as $rows) {
            foreach ($rows as $dist) {
                if ($dist->remainingAmount() > 0) {
                    $open[] = ['dist' => $dist, 'sisa' => $dist->remainingAmount()];
                }
            }

            $lebih = (int) $rows->sum(fn ($d) => max(0, $d->paid_amount - $d->totalValue()));
            foreach ($open as $i => $row) {
                $bayar = min($lebih, $row['sisa']);
                $open[$i]['sisa'] -= $bayar;
                $lebih -= $bayar;
            }
            $open = array_values(array_filter($open, fn ($row) => $row['sisa'] > 0));
        }

        return collect($open);
    }

    /** @return Collection<int, int> customer_id => total utang, terbesar dulu; yang lunas tidak ikut */
    public function totals(): Collection
    {
        return Distribution::with(['customer', 'period'])
            ->whereIn('customer_id', Distribution::select('customer_id')->where('payment_status', '!=', 'paid'))
            ->get()
            ->groupBy('customer_id')
            ->map(fn ($rows) => (int) $this->outstanding($rows)->sum('sisa'))
            ->filter()
            ->sortDesc();
    }
}
