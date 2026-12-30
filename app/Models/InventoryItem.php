<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use SoftDeletes;

    public const CATEGORIES = ['ingredient', 'chicken', 'beverage', 'packaging', 'other'];

    protected $guarded = [];

    protected $casts = ['stock' => 'float', 'low_stock_level' => 'float', 'average_cost' => 'float', 'cost_is_estimate' => 'boolean'];

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeLow(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereColumn('stock', '<=', 'low_stock_level')->where('low_stock_level', '>', 0)
            ->orWhere('stock', '<', 0));
    }
}
