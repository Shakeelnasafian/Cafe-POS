<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryArea extends Model
{
    protected $guarded = [];

    protected $casts = ['day_charge' => 'float', 'night_charge' => 'float', 'is_active' => 'boolean'];

    /** Near areas are usually free in the day; every area can have a night charge. */
    public function charge(): float
    {
        return Setting::isBetween('night_starts', 'night_ends') ? $this->night_charge : $this->day_charge;
    }
}
