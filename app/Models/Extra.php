<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Extra extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'is_available' => 'boolean', 'recipe_is_estimate' => 'boolean'];

    public function recipe(): MorphMany
    {
        return $this->morphMany(RecipeItem::class, 'recipeable');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }
}
