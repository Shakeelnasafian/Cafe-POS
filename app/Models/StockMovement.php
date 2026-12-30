<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    /** Append-only: corrections are new movements, never edits. */
    public const MANUAL = ['stock_in', 'stock_out', 'wastage', 'count'];

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['quantity' => 'float', 'balance_after' => 'float', 'unit_cost' => 'float', 'occurred_at' => 'datetime'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
