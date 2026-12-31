<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The village or town at a position, from OpenStreetMap's free Nominatim service.
 *
 * Its rules (https://operations.osmfoundation.org/policies/nominatim/) shape this class: at most one request a second
 * for the whole site, answers are kept, no personal data, credit to OpenStreetMap on the page, and a switch
 * in Settings to stop using it. An order never depends on it: without an answer the customer types the name.
 */
class PlaceName
{
    public static function at(float $lat, float $lng): ?string
    {
        if (! Setting::read('find_place_names')) {
            return null;
        }
        // Three decimals is about 100 metres: enough for a village, and it does not point at someone's house.
        [$lat, $lng] = [number_format($lat, 3, '.', ''), number_format($lng, 3, '.', '')];
        $key = "place-name:$lat,$lng";
        if (($known = Cache::get($key)) !== null) {
            return $known ?: null;
        }
        // Two seconds, because the cache counts whole seconds and one could end early.
        if (Cache::has('place-name-paused') || ! Cache::add('place-name-turn', true, 2)) {
            return null;
        }
        try {
            $answer = Http::withUserAgent(config('services.nominatim.agent'))->connectTimeout(3)->timeout(5)
                ->get(config('services.nominatim.url').'/reverse', ['format' => 'jsonv2', 'lat' => $lat, 'lon' => $lng, 'zoom' => 15, 'accept-language' => 'en'])
                ->throw()->json();
        } catch (Throwable $e) {
            report($e);
            // Refused or down: leave it alone for a while.
            Cache::put('place-name-paused', true, now()->addHour());

            return null;
        }
        $name = self::name($answer['address'] ?? []);
        Cache::put($key, $name, now()->addDays(30));

        return $name ?: null;
    }

    /** The smallest named place and the town around it, such as "Mandani, Charsadda". */
    private static function name(array $address): string
    {
        $first = fn (array $keys) => collect($keys)->map(fn ($k) => $address[$k] ?? null)->first(fn ($v) => filled($v));

        return mb_substr(collect([
            $first(['neighbourhood', 'quarter', 'hamlet', 'isolated_dwelling', 'suburb']),
            $first(['village', 'town', 'city', 'municipality']),
        ])->filter()->unique()->implode(', '), 0, 80);
    }
}
