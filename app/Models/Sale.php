<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $guarded = [];

    protected $casts = [
        'subtotal' => 'float', 'discount_value' => 'float', 'discount_amount' => 'float', 'delivery_charge' => 'float', 'total' => 'float',
        'cost_total' => 'float', 'amount_received' => 'float', 'change_due' => 'float', 'food_made' => 'boolean',
        'sold_at' => 'datetime', 'cancelled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
