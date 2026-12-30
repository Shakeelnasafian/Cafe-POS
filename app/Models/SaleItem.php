<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'integer', 'unit_price' => 'float', 'unit_cost' => 'float', 'line_total' => 'float',
        'extras' => 'array', 'contents' => 'array',
    ];
}
