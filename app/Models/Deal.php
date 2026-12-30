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

    /** On sale only while every item in it can be served. Relations: items.variant.product, items.options.product. */
    public function canSell(): bool
    {
        return ! $this->trashed() && $this->is_available
            && $this->items->every(fn ($i) => $i->options->isEmpty() ? $i->variant->canSell(true) : $i->options->contains(fn ($v) => $v->canSell(true)));
    }

    public function items(): HasMany
    {
        // Choices are matched by position, so the order must never vary.
        return $this->hasMany(DealItem::class)->orderBy('id');
    }
}
