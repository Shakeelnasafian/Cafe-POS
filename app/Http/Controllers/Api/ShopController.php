<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\DeliveryArea;
use App\Models\OnlineOrder;
use App\Models\Setting;
use App\Services\OnlineOrderService;
use App\Support\Delivery;
use App\Support\PlaceName;
use Illuminate\Http\Request;

/** The only endpoints open to the public. Return nothing here that a customer should not see. */
class ShopController extends Controller
{
    public function show()
    {
        $s = Setting::values();

        return CatalogController::menu() + [
            'areas' => DeliveryArea::where('is_active', true)->orderBy('km')->orderBy('name')->get()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'charge' => $a->charge(INF), 'small_charge' => $a->charge(0)]),
            'shop' => [
                'name' => $s['business_name'], 'phone' => $s['business_phone'], 'whatsapp' => $s['whatsapp_number'], 'address' => $s['business_address'],
                'open' => OnlineOrderService::isOpen(), 'enabled' => (bool) $s['online_enabled'], 'opens' => $s['online_opens'], 'closes' => $s['online_closes'],
                'free_from' => (float) $s['free_delivery_from'], 'can_locate' => (bool) $s['shop_location'], 'night' => Setting::isBetween('night_starts', 'night_ends'),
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
        $order = $orders->place($request->validated());

        return response()->json($this->track($order), $order->wasRecentlyCreated ? 201 : 200);
    }

    /** Anyone with the link can open this, so it leaves out the phone number and address. */
    public function track(OnlineOrder $order)
    {
        return ['data' => [
            ...$order->only('token', 'status', 'type', 'area', 'subtotal', 'delivery_charge', 'total', 'reject_reason', 'created_at'),
            'number' => $order->number(),
            'items' => array_map(fn ($i) => array_intersect_key($i, array_flip(['name', 'quantity', 'line_total', 'extras', 'contents'])), $order->items),
        ]];
    }
}
