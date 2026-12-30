<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Validation\ValidationException;

class Delivery
{
    /** So much per km. Free only when it is near, in the day, and the order is large enough. */
    public static function charge(float $km, float $food): float
    {
        $free = $km <= (float) Setting::read('free_delivery_km')
            && $food >= (float) Setting::read('free_delivery_from')
            && ! Setting::isBetween('night_starts', 'night_ends');

        return $free ? 0.0 : round($km * (float) Setting::read('delivery_per_km'));
    }

    /**
     * Km from the cafe, to one decimal. Measured in a straight line on our own server, so it is free and private,
     * plus a set percentage because roads bend.
     */
    public static function kmFromShop(float $lat, float $lng): float
    {
        if (! $shop = Setting::read('shop_location')) {
            throw ValidationException::withMessages(['location' => 'Choose your area from the list instead.']);
        }
        [$shopLat, $shopLng] = array_map('floatval', explode(',', $shop));
        $a = sin(deg2rad($lat - $shopLat) / 2) ** 2
            + cos(deg2rad($shopLat)) * cos(deg2rad($lat)) * sin(deg2rad($lng - $shopLng) / 2) ** 2;
        $km = round(2 * 6371 * asin(min(1, sqrt($a))) * (1 + Setting::read('delivery_road_extra') / 100), 1);

        $max = (float) Setting::read('delivery_max_km');
        if ($km > $max) {
            throw ValidationException::withMessages(['location' => "You are about $km km away and we deliver up to $max km. Please call us or choose pickup."]);
        }

        return $km;
    }
}
