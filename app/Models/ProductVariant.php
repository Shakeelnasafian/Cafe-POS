<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'purchase_price' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function recipe(): MorphMany
    {
        return $this->morphMany(RecipeItem::class, 'recipeable');
    }

    /** "Zinger Burger", or "Chicken Pizza (Large)" when the product has sizes. */
    public function label(): string
    {
        return $this->name === 'Regular' ? $this->product->name : "{$this->product->name} ({$this->name})";
    }
}
