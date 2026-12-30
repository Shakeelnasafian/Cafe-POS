<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['opening_balance' => 'float'];

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** What we still owe: opening balance + received purchases - payments. */
    public function scopeWithBalance(Builder $query): void
    {
        $query->withSum(['purchases as purchased' => fn ($q) => $q->where('status', 'received')], 'total')
            ->withSum('payments as paid', 'amount');
    }

    public function balance(): float
    {
        return round($this->opening_balance + (float) $this->purchased - (float) $this->paid, 2);
    }
}
