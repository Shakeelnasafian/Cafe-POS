<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryArea extends Model
{
    protected $guarded = [];

    protected $casts = ['day_charge' => 'float', 'night_charge' => 'float', 'is_active' => 'boolean'];

    /** Free daytime delivery is for orders large enough; smaller ones pay the usual (night) charge. */
    public function charge(float $food): float
    {
        $free = $this->day_charge == 0 && $food >= (float) Setting::read('free_delivery_from');
        $night = Setting::isBetween('night_starts', 'night_ends');

        return $night || ($this->day_charge == 0 && ! $free) ? $this->night_charge : $this->day_charge;
    }
}
