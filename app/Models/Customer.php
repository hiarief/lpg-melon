<?php

namespace App\Models;

use App\Models\Distribution;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'type', 'outlet_id', 'is_active'];

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class);
    }

    /** Harga jual per tabung untuk isian awal form; tetap bisa diubah saat input. */
    public const PRICE = 18_500;

    public const OUTLET_PRICE = 18_000;

    /** Bukan penjualan (dipakai sendiri, bocor, jatah sopir): dicatat seharga modal. */
    public const AT_COST = ['Rumah', 'Bocor', 'Sopir'];

    public function defaultPrice(Period $period): int
    {
        return match (true) {
            in_array($this->name, self::AT_COST, true) => $period->cost_price,
            $this->outlet_id !== null => self::OUTLET_PRICE,
            default => self::PRICE,
        };
    }

    public function isContract(): bool
    {
        return $this->type === 'contract';
    }

    /** Tolak nama yang sudah dipakai pelanggan lain (huruf besar/kecil diabaikan). */
    public static function rejectDuplicateName(string $name, ?int $exceptId = null): void
    {
        $same = static::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderByDesc('is_active')->first();

        if ($same) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => $same->is_active
                ? "{$same->name} sudah terdaftar. Pakai yang sudah ada, atau bedakan namanya."
                : "{$same->name} sudah terdaftar tetapi nonaktif. Aktifkan dulu di Data Master."]);
        }
    }
}
