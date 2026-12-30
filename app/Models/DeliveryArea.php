<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryArea extends Model
{
    protected $guarded = [];

    protected $casts = ['km' => 'float', 'is_active' => 'boolean'];

    /** So much per km. Free only when it is near, in the day, and the order is large enough. */
    public function charge(float $food): float
    {
        $free = $this->km <= (float) Setting::read('free_delivery_km')
            && $food >= (float) Setting::read('free_delivery_from')
            && ! Setting::isBetween('night_starts', 'night_ends');

        return $free ? 0.0 : round($this->km * (float) Setting::read('delivery_per_km'));
    }
}
