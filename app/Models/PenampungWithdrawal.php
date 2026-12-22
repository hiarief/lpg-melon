<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uang keluar dari rekening penampung di luar transfer DO (dipakai pribadi, dll). */
class PenampungWithdrawal extends Model
{
    protected $casts = ['withdrawal_date' => 'date'];

    protected $fillable = ['period_id', 'withdrawal_date', 'amount', 'notes'];

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }
}
