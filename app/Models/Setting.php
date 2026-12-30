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

    /** The trading day a moment belongs to: a 1 am sale counts towards the evening before. */
    public static function businessDate(?CarbonInterface $at = null): string
    {
        return ($at ?? now())->copy()->subHours((int) static::read('day_starts_at'))->toDateString();
    }
}
