<?php

namespace App\Models;

use App\Models\CourierDeposit;
use App\Models\Distribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Courier extends Model
{
    protected $fillable = ['name', 'wage_per_unit', 'is_active'];

    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class);
    }
    public function deposits(): HasMany
    {
        return $this->hasMany(CourierDeposit::class);
    }
}