<?php

namespace App\Services;

use App\Exceptions\PricesChanged;
use App\Models\ActivityLog;
use App\Models\DeliveryArea;
use App\Models\OnlineOrder;
use App\Models\Setting;
use App\Models\User;
use App\Support\Delivery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** new -> accepted -> on_the_way (delivery) or ready (pickup) -> completed. Also rejected and cancelled. */
class OnlineOrderService
{
    public function __construct(private SaleService $sales) {}

    public static function isOpen(): bool
    {
        return Setting::read('online_enabled') && Setting::isBetween('online_opens', 'online_closes');
    }

    /** @param array<string, mixed> $data validated by StoreOrderRequest */
    public function place(array $data): OnlineOrder
    {
        if ($existing = OnlineOrder::where('uuid', $data['uuid'])->first()) {
            return $existing;
        }
        if (! self::isOpen()) {
            throw ValidationException::withMessages(['shop' => 'We are not taking online orders right now.']);
        }
        if (OnlineOrder::where('customer_phone', $data['customer_phone'])->where('status', 'new')->count() >= 3) {
            throw ValidationException::withMessages(['customer_phone' => 'You already have orders waiting for our reply. We will call you soon.']);
        }

        // Delivered orders do not count, so a good customer is never stopped.
        if (OnlineOrder::where('customer_phone', $data['customer_phone'])->where('status', '!=', 'completed')->where('created_at', '>=', now()->subDay())->count() >= 6) {
            throw ValidationException::withMessages(['customer_phone' => 'This number has made many orders today. Please call us to order.']);
        }

        // Prices always come from our menu, never from the customer's device.
        $lines = $this->sales->price($data['items']);
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        if ($subtotal > ($most = Setting::read('online_max_total'))) {
            throw ValidationException::withMessages(['items' => 'Online orders go up to Rs '.number_format($most).' of food. Please call us for a larger order.']);
        }
        $delivery = $data['type'] === 'delivery';
        // The phone's location is exact, so it wins over an area from the list.
        $located = $delivery && isset($data['lat']);
        $km = $located ? Delivery::kmFromShop($data['lat'], $data['lng']) : null;
        $area = $delivery && ! $located ? DeliveryArea::where('is_active', true)->find($data['delivery_area_id'] ?? null) : null;
        if ($delivery && ! $located && ! $area) {
            throw ValidationException::withMessages(['delivery_area_id' => 'We do not deliver to this area now. Choose another or pick up.']);
        }
        $km ??= $area?->km;
        $charge = $delivery ? Delivery::charge($km, $subtotal) : 0.0;
        $total = round($subtotal + $charge, 2);
        if (isset($data['expected_total']) && abs($data['expected_total'] - $total) >= 0.01) {
            throw new PricesChanged($total);
        }

        try {
            return OnlineOrder::create([
                'uuid' => $data['uuid'], 'token' => Str::random(32), 'type' => $data['type'],
                'customer_name' => $data['customer_name'], 'customer_phone' => $data['customer_phone'],
                'address' => $delivery ? $data['address'] : null, 'area' => $located ? "$km km from the cafe" : $area?->name, 'km' => $km,
                'lat' => $located ? $data['lat'] : null, 'lng' => $located ? $data['lng'] : null, 'note' => $data['note'] ?? null,
                'items' => array_map(fn ($l) => array_diff_key($l, ['unit_cost' => 1]), $lines),
                'subtotal' => $subtotal, 'delivery_charge' => $charge, 'total' => $total,
            ])->refresh();
        } catch (UniqueConstraintViolationException $e) {
            return OnlineOrder::where('uuid', $data['uuid'])->first() ?? throw $e;
        }
    }

    /** Take the order: deducts stock and opens a sale that is unpaid until the food is handed over. */
    public function accept(OnlineOrder $order, User $by): OnlineOrder
    {
        return $this->change($order, $by, ['new'], function (OnlineOrder $order) use ($by) {
            $sale = $this->sales->create([
                'uuid' => $order->uuid,
                'online' => true,
                'order_type' => $order->type === 'delivery' ? 'delivery' : 'takeaway',
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'customer_address' => $order->address ? "{$order->address}, {$order->area}" : null,
                'note' => $order->note,
                'delivery_charge' => $order->delivery_charge,
                'payment_method' => 'cash',
                'items' => array_map(fn ($l) => [
                    'type' => $l['deal_id'] ? 'deal' : 'product',
                    'id' => $l['deal_id'] ?? $l['product_variant_id'],
                    'quantity' => $l['quantity'],
                    'unit_price' => $l['unit_price'],
                    'extras' => $l['extras'] ?? [],
                ] + ($l['contents'] ? ['parts' => $l['contents']] : []), $order->items),
            ], $by);

            return ['status' => 'accepted', 'sale_id' => $sale->id, 'accepted_at' => now()];
        });
    }

    public function reject(OnlineOrder $order, User $by, string $reason): OnlineOrder
    {
        return $this->change($order, $by, ['new'], fn () => ['status' => 'rejected', 'reject_reason' => $reason, 'finished_at' => now()]);
    }

    /** Move to the next step. The last step is where the cash arrives and the sale counts. */
    public function advance(OnlineOrder $order, User $by): OnlineOrder
    {
        return $this->change($order, $by, ['accepted', 'on_the_way', 'ready'], function (OnlineOrder $order) {
            if ($order->status === 'accepted') {
                return ['status' => $order->type === 'delivery' ? 'on_the_way' : 'ready', 'sent_at' => now()];
            }
            $this->sales->complete($order->sale);

            return ['status' => 'completed', 'finished_at' => now()];
        });
    }

    private function change(OnlineOrder $order, User $by, array $from, callable $work): OnlineOrder
    {
        return DB::transaction(function () use ($order, $by, $from, $work) {
            $order = OnlineOrder::lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, $from, true)) {
                throw ValidationException::withMessages(['order' => 'This order was already changed by someone else. Refresh to see it.']);
            }
            $order->update($work($order) + ['handled_by' => $by->id]);
            ActivityLog::record("order.{$order->status}", "Online order {$order->number()}: ".str_replace('_', ' ', $order->status).($order->reject_reason ? " ({$order->reject_reason})" : ''), $order, $by);

            return $order;
        }, attempts: 3);
    }
}
