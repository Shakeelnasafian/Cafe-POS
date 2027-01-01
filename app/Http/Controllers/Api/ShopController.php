<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\DeliveryArea;
use App\Models\OnlineOrder;
use App\Models\Setting;
use App\Services\OnlineOrderService;
use App\Support\Delivery;
use App\Support\Mobile;
use App\Support\PlaceName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** The only endpoints open to the public. Return nothing here that a customer should not see. */
class ShopController extends Controller
{
    private const MOST_PER_ADDRESS = 40;

    public function show()
    {
        return self::menu();
    }

    /** Also written into the customers' page itself, so the menu is there at once. */
    public static function menu(): array
    {
        $s = Setting::values();

        return CatalogController::menu() + [
            'areas' => DeliveryArea::where('is_active', true)->orderBy('km')->orderBy('name')->get()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'charge' => $a->charge(INF), 'small_charge' => $a->charge(0)]),
            'shop' => [
                'name' => $s['business_name'], 'phone' => $s['business_phone'], 'whatsapp' => $s['whatsapp_number'], 'address' => $s['business_address'],
                'open' => OnlineOrderService::isOpen(), 'enabled' => (bool) $s['online_enabled'], 'opens' => $s['online_opens'], 'closes' => $s['online_closes'],
                'free_from' => (float) $s['free_delivery_from'], 'can_locate' => (bool) $s['shop_location'], 'night' => Setting::isBetween('night_starts', 'night_ends'),
                'night_starts' => $s['night_starts'], 'night_ends' => $s['night_ends'], 'free_km' => (float) $s['free_delivery_km'],
                'delivery_minutes' => $s['delivery_minutes'], 'pickup_minutes' => $s['pickup_minutes'],
                'max_each' => StoreOrderRequest::MAX_EACH, 'max_total' => (int) $s['online_max_total'],
                'map' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($s['shop_location'] ?: "{$s['business_name']}, {$s['business_address']}"),
            ],
        ];
    }

    /** Nothing is stored here; the location is kept only on an order. */
    public function distance(Request $request)
    {
        $at = $request->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        $km = Delivery::kmFromShop($at['lat'], $at['lng']);

        return ['km' => $km, 'charge' => Delivery::charge($km, INF), 'small_charge' => Delivery::charge($km, 0)];
    }

    /** Kept apart from the distance, so a slow map service never holds up the charge. */
    public function place(Request $request)
    {
        $at = $request->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        // Only near the cafe, so nobody can use this to look up the rest of the world.
        Delivery::kmFromShop($at['lat'], $at['lng']);

        return ['name' => PlaceName::at($at['lat'], $at['lng'])];
    }

    public function order(StoreOrderRequest $request, OnlineOrderService $orders)
    {
        // Counts orders that went through, not tries. Generous, because customers on one mobile network can share an address.
        $key = 'orders-today:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MOST_PER_ADDRESS) && OnlineOrder::where('uuid', $request->validated('uuid'))->doesntExist()) {
            throw ValidationException::withMessages(['shop' => 'We cannot take more online orders from this internet connection today. Please call us.']);
        }
        $order = $orders->place($request->validated());
        if ($order->wasRecentlyCreated) {
            RateLimiter::hit($key, 86400);
        }

        return response()->json($this->track($order), $order->wasRecentlyCreated ? 201 : 200);
    }

    /** Anyone with the link can open this, so it leaves out the phone number and address. */
    public function track(OnlineOrder $order)
    {
        return ['data' => self::forCustomer($order)];
    }

    /** The orders a phone remembers, newest first. Orders that no longer exist are left out. */
    public function mine(Request $request)
    {
        $tokens = $request->validate(['tokens' => 'required|array|max:30', 'tokens.*' => 'string|size:32'])['tokens'];

        return ['data' => OnlineOrder::whereIn('token', $tokens)->latest('id')->get()->map(self::forCustomer(...))];
    }

    /** For an order made on another phone. Needs both the number of the order and the phone number it was made with. */
    public function find(Request $request)
    {
        $data = $request->validate(['number' => 'required|string|max:20', 'phone' => 'required|string|max:20']);
        $order = OnlineOrder::where('id', (int) preg_replace('/\D/', '', $data['number']))->where('customer_phone', Mobile::normalize($data['phone']))->first();
        if (! $order) {
            throw ValidationException::withMessages(['number' => 'We found no order with this order number and mobile number. Check both and try again.']);
        }

        return $this->track($order);
    }

    private static function forCustomer(OnlineOrder $order): array
    {
        return [
            ...$order->only('token', 'status', 'type', 'area', 'subtotal', 'delivery_charge', 'total', 'reject_reason', 'created_at', 'accepted_at', 'sent_at', 'finished_at'),
            'number' => $order->number(),
            'items' => array_map(fn ($i) => array_intersect_key($i, array_flip(['name', 'quantity', 'line_total', 'extras', 'contents'])), $order->items),
        ];
    }
}
