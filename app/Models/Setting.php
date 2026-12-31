<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const DEFAULTS = [
        'business_name' => 'Watan Cafe',
        'business_address' => '',
        'business_phone' => '',
        'bill_footer' => 'Thank you for your visit',
        'invoice_prefix' => 'INV-',
        'paper_size' => '80mm',
        'day_starts_at' => 5,
        'block_short_stock' => false,
        // Online ordering stays off until areas and hours are entered.
        'online_enabled' => false,
        'online_opens' => '11:00',
        'online_closes' => '02:00',
        // Where the cafe is, as "latitude,longitude". Customers can share their location once this is set.
        'shop_location' => null,
        // Look up the customer's village on OpenStreetMap. Sends a rounded position only.
        'find_place_names' => true,
        'delivery_max_km' => 5,
        'delivery_road_extra' => 30,
        'delivery_per_km' => 50,
        'free_delivery_km' => 2,
        'free_delivery_from' => 0,
        'night_starts' => '18:00',
        'night_ends' => '06:00',
    ];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'json'];

    /** @return array<string, mixed> */
    public static function values(): array
    {
        return Cache::rememberForever('settings', fn () => static::all()->pluck('value', 'key')->all()) + self::DEFAULTS;
    }

    public static function read(string $key): mixed
    {
        return static::values()[$key];
    }

    public static function write(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('settings');
    }

    /** Is it now between two clock times? Works across midnight. Equal times mean all day. */
    public static function isBetween(string $from, string $to): bool
    {
        [$now, $from, $to] = [now()->format('H:i'), static::read($from), static::read($to)];

        return $from < $to ? $now >= $from && $now < $to : $now >= $from || $now < $to;
    }

    /** The trading day a moment belongs to: a 1 am sale counts towards the evening before. */
    public static function businessDate(?CarbonInterface $at = null): string
    {
        return ($at ?? now())->copy()->subHours((int) static::read('day_starts_at'))->toDateString();
    }
}
