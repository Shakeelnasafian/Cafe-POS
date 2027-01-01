<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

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
        // About how long an order takes, in minutes. Customers see nothing until these are filled in.
        'delivery_minutes' => null,
        'pickup_minutes' => null,
        // A larger order than this, in rupees of food, needs a phone call. It limits what a prank can cost.
        'online_max_total' => 20000,
        // Customers can send their order to this number on WhatsApp.
        'whatsapp_number' => null,
        // New online orders are emailed here once there is also a Brevo key.
        'alert_email' => null,
        'alert_from' => null,
        'brevo_key' => null,
    ];

    /** Encrypted in the database and left out of values(), which pages and tills receive. */
    private const SECRET = ['brevo_key'];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'json'];

    /** @return array<string, mixed> */
    public static function values(): array
    {
        return array_diff_key(self::stored(), array_flip(self::SECRET)) + array_diff_key(self::DEFAULTS, array_flip(self::SECRET));
    }

    /** @return array<string, mixed> */
    private static function stored(): array
    {
        return Cache::rememberForever('settings', fn () => static::all()->pluck('value', 'key')->all());
    }

    public static function secret(string $key): ?string
    {
        try {
            return ($value = self::stored()[$key] ?? null) ? Crypt::decryptString($value) : null;
        } catch (DecryptException) {
            // Restored on a server with another APP_KEY: it has to be entered again.
            return null;
        }
    }

    public static function read(string $key): mixed
    {
        return static::values()[$key];
    }

    public static function write(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            if (in_array($key, self::SECRET, true) && $value !== null) {
                $value = Crypt::encryptString($value);
            }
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
