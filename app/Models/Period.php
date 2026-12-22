<?php

namespace App\Models;

use App\Models\AccountTransfer;
use App\Models\CourierDeposit;
use App\Models\DailyExpense;
use App\Models\DeliveryOrder;
use App\Models\Distribution;
use App\Models\OutletContractPayment;
use App\Models\Saving;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;

class Period extends Model
{
    protected $fillable = ['year', 'month', 'label', 'status', 'cost_price', 'opening_stock', 'opening_cash', 'opening_penampung', 'opening_surplus', 'opening_do_unpaid_qty'];

    /** Harga modal per tabung jika belum ada periode sebelumnya */
    public const DEFAULT_COST_PRICE = 16_000;

    protected $attributes = ['cost_price' => self::DEFAULT_COST_PRICE];

    protected $casts = ['status' => 'string', 'cost_price' => 'integer'];

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }
    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class);
    }
    public function dailyExpenses(): HasMany
    {
        return $this->hasMany(DailyExpense::class);
    }
    public function courierDeposits(): HasMany
    {
        return $this->hasMany(CourierDeposit::class);
    }
    public function accountTransfers(): HasMany
    {
        return $this->hasMany(AccountTransfer::class);
    }
    public function penampungWithdrawals(): HasMany
    {
        return $this->hasMany(PenampungWithdrawal::class);
    }
    public function outletContractPayments(): HasMany
    {
        return $this->hasMany(OutletContractPayment::class);
    }
    public function savings(): HasMany
    {
        return $this->hasMany(Saving::class);
    }

    /** Saldo tabungan bulan ini (opening + surplus masuk - pengambilan) */
    public function totalSavingsBalance(): int
    {
        $in = $this->savings()->where('type', 'in')->sum('amount');
        $out = $this->savings()->where('type', 'out')->sum('amount');
        return $this->opening_surplus + $in - $out;
    }

    /**
     * DO murni bulan ini — TIDAK termasuk carry-over dari bulan lalu.
     * Carry-over hanya piutang lama, bukan stok masuk baru.
     */
    public function totalDoQty(): int
    {
        return $this->deliveryOrders()->where(fn($q) => $q->whereNull('notes')->orWhere('notes', 'not like', '%Carry-over%'))->sum('qty');
    }

    /**
     * DO carry-over saja (piutang bawaan dari bulan lalu).
     * Ini BUKAN stok masuk baru, sudah masuk di opening_stock.
     */
    public function totalCarryoverQty(): int
    {
        return $this->deliveryOrders()->where('notes', 'like', '%Carry-over%')->sum('qty');
    }

    /** Total distribusi bulan ini */
    public function totalDistQty(): int
    {
        return $this->distributions()->sum('qty');
    }

    /** Total nilai penjualan bruto */
    public function totalSales(): int
    {
        // total_value adalah generated column, hitung manual
        $rows = $this->distributions()->get(['qty', 'price_per_unit']);
        return $rows->sum(fn($d) => $d->qty * $d->price_per_unit);
    }

    /** Total setoran kurir ke penampung */
    public function totalCourierDeposits(): int
    {
        return $this->courierDeposits()->sum('amount');
    }

    /**
     * Saldo rekening penampung. Biaya admin dibayar kurir di luar nominal setoran,
     * jadi penampung menerima `amount` penuh. Surplus sudah termasuk dalam nominal
     * transfer, jadi tidak dikurangi lagi.
     */
    public function penampungBalance(): int
    {
        return (int) ($this->opening_penampung + $this->totalCourierDeposits() - $this->totalTransfers()
            - $this->penampungWithdrawals()->sum('amount'));
    }

    /** Saldo kas fisik akhir bulan, rumus sama dengan halaman Cashflow. */
    public function cashBalance(): int
    {
        return (int) ($this->opening_cash + $this->distributions()->sum('paid_amount')
            - $this->dailyExpenses()->sum('amount')
            - $this->courierDeposits()->sum('amount') - $this->courierDeposits()->sum('admin_fee'));
    }

    /** Total transfer penampung ke rek utama */
    public function totalTransfers(): int
    {
        return $this->accountTransfers()->sum('amount');
    }

    /** Total surplus dari semua transfer (tabungan di rek utama) */
    public function totalSurplus(): int
    {
        return $this->accountTransfers()->sum('surplus');
    }

    /** Sisa piutang DO yang belum terlunasi (hanya DO non-carry-over bulan ini) */
    public function unpaidDoValue(): int
    {
        return $this->deliveryOrders()
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->get()
            ->sum(fn($d) => $d->remainingAmount());
    }

    public static function current(): ?self
    {
        return self::where('status', 'open')->latest('id')->first();
    }

    /**
     * Periode untuk halaman: yang diminta, atau yang sedang buka, atau yang terakhir.
     * Setelah tutup bulan belum tentu ada periode buka, jadi jangan langsung 404.
     */
    public static function resolve(int|string|null $id): self
    {
        if ($id) {
            return self::findOrFail($id);
        }

        return self::current()
            ?? self::orderByDesc('year')->orderByDesc('month')->first()
            ?? throw new HttpResponseException(
                redirect()->route('periods.index')->with('error', 'Belum ada periode. Buat periode dulu.')
            );
    }

    public function firstDate(): string
    {
        return Carbon::create($this->year, $this->month, 1)->toDateString();
    }

    public function lastDate(): string
    {
        return Carbon::create($this->year, $this->month, 1)->endOfMonth()->toDateString();
    }

    /** Isian awal input tanggal: hari ini, atau kosong jika hari ini di luar bulan periode. */
    public function defaultDate(): string
    {
        $today = now()->toDateString();

        return $today >= $this->firstDate() && $today <= $this->lastDate() ? $today : '';
    }

    /** Aturan validasi tanggal transaksi: harus di dalam bulan periodenya. */
    public static function dateRules(int|string|null $periodId): array
    {
        return ['bail', 'required', 'date', function (string $attribute, mixed $value, \Closure $fail) use ($periodId) {
            $period = self::find($periodId);
            $date = Carbon::parse($value)->toDateString();

            if ($period && ($date < $period->firstDate() || $date > $period->lastDate())) {
                $fail("Tanggal harus di bulan {$period->label}. Untuk bulan lain, pakai periode bulan itu.");
            }
        }];
    }
}
