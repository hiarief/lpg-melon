<?php

namespace App\Models;

use App\Models\AccountTransfer;
use App\Models\Outlet;
use App\Models\Period;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DeliveryOrder extends Model
{
    protected $casts = [
        'do_date' => 'date', // 🔥 INI KUNCINYA
    ];
    protected $fillable = ['period_id', 'outlet_id', 'do_date', 'qty', 'price_per_unit', 'payment_status', 'paid_amount', 'notes'];

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
    public function transfers(): BelongsToMany
    {
        return $this->belongsToMany(AccountTransfer::class, 'account_transfer_do', 'delivery_order_id', 'account_transfer_id')->withPivot('amount_allocated');
    }

    public function totalValue(): int
    {
        return $this->qty * $this->price_per_unit;
    }

    public function remainingAmount(): int
    {
        return max(0, $this->totalValue() - $this->paid_amount);
    }

    /**
     * DO yang masih boleh dibayar dari periode $period, urut prioritas pelunasan:
     * periode lama → carry-over → bulan ini.
     * DO lama yang outlet-nya punya carry-over di periode lebih baru tidak ikut,
     * karena hutangnya sudah dipindah ke DO carry-over tersebut.
     */
    public static function payableFor(Period $period): Collection
    {
        return self::with(['outlet', 'period'])
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->whereHas('period', fn ($q) => $q->whereRaw('year * 12 + month <= ?', [$period->year * 12 + $period->month]))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('delivery_orders as co')
                ->join('periods as cp', 'cp.id', '=', 'co.period_id')
                ->crossJoin('periods as op')
                ->whereColumn('op.id', 'delivery_orders.period_id')
                ->whereColumn('co.outlet_id', 'delivery_orders.outlet_id')
                ->where('co.notes', 'like', '%Carry-over%')
                ->whereRaw('cp.year * 12 + cp.month > op.year * 12 + op.month'))
            ->get()
            ->sortBy([
                fn ($a, $b) => ($a->period->year * 12 + $a->period->month) <=> ($b->period->year * 12 + $b->period->month),
                fn ($a, $b) => str_contains($b->notes ?? '', 'Carry-over') <=> str_contains($a->notes ?? '', 'Carry-over'),
                fn ($a, $b) => [$a->do_date, $a->id] <=> [$b->do_date, $b->id],
            ])
            ->values();
    }

    /** Tolak alokasi manual yang melebihi nominal transfer atau menunjuk DO yang tidak bisa dibayar. */
    public static function validateAllocations(array $allocations, int $amount, Period $period): void
    {
        $allocations = collect($allocations);

        if ($allocations->sum(fn ($a) => (int) $a['amount']) > $amount) {
            throw ValidationException::withMessages([
                'do_allocations' => 'Total alokasi DO melebihi nominal transfer.',
            ]);
        }

        $payableIds = self::payableFor($period)->pluck('id');

        if ($allocations->contains(fn ($a) => ! $payableIds->contains((int) $a['do_id']))) {
            throw ValidationException::withMessages([
                'do_allocations' => 'Ada DO yang sudah lunas atau sudah dipindah ke carry-over.',
            ]);
        }
    }

    /** Recalculate paid_amount from pivot table & update status */
    public function recalcPayment(): void
    {
        $paid = $this->transfers()->sum('account_transfer_do.amount_allocated');
        $this->paid_amount = $paid;
        $total = $this->totalValue();
        $this->payment_status = $paid <= 0 ? 'unpaid' : ($paid >= $total ? 'paid' : 'partial');
        $this->save();
    }

    // public function setDoDateAttribute($value)
    // {
    //     $this->attributes['do_date'] = \Carbon\Carbon::createFromFormat('d/m/Y', $value)
    //         ->format('Y-m-d');
    // }
}
