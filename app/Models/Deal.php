<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'is_available' => 'boolean'];

    /** On sale only while every product in it is. Relations: items.variant.product. */
    public function canSell(): bool
    {
        return ! $this->trashed() && $this->is_available
            && $this->items->every(fn ($i) => $i->variant->product->is_available && ! $i->variant->product->trashed());
    }

    public function items(): HasMany
    {
        return $this->hasMany(DealItem::class);
    }
}
