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

    protected $casts = ['price' => 'float', 'purchase_price' => 'float', 'recipe_is_estimate' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function recipe(): MorphMany
    {
        return $this->morphMany(RecipeItem::class, 'recipeable');
    }

    /** Inside a deal the quantity already says "8", so "Hot Wings (1 piece)" is just "Hot Wings". */
    public function dealLabel(): string
    {
        return str_replace(' (1 piece)', '', $this->label());
    }

    /** A price of 0 means it is sold only as part of a deal. Relation: product. */
    public function canSell(bool $inDeal = false): bool
    {
        return ! $this->trashed() && ! $this->product->trashed() && $this->product->is_available && ($inDeal || $this->price > 0);
    }

    /** "Zinger Burger", or "Chicken Pizza (Large)" when the product has sizes. */
    public function label(): string
    {
        return $this->name === 'Regular' ? $this->product->name : "{$this->product->name} ({$this->name})";
    }
}
