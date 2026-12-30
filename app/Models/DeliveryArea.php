<?php

namespace App\Models;

use App\Support\Delivery;
use Illuminate\Database\Eloquent\Model;

class DeliveryArea extends Model
{
    protected $guarded = [];

    protected $casts = ['km' => 'float', 'is_active' => 'boolean'];

    public function charge(float $food): float
    {
        return Delivery::charge($this->km, $food);
    }
}
