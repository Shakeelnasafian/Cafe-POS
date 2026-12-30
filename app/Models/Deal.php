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

    public function items(): HasMany
    {
        return $this->hasMany(DealItem::class);
    }
}
