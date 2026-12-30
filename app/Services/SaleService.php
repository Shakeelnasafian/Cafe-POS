<?php

namespace App\Services;

use App\Exceptions\PricesChanged;
use App\Models\ActivityLog;
use App\Models\Deal;
use App\Models\Extra;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Units;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    /** @var list<string> shortages found by the last create() */
    public array $warnings = [];

    public function __construct(private StockService $stock, private RecipeService $recipes) {}

    /**
     * Record a sale and deduct its ingredients, all or nothing.
     * Sending the same uuid again returns the first sale untouched.
     *
     * @param  array<string, mixed>  $data  validated by StoreSaleRequest
     */
    public function create(array $data, User $by): Sale
    {
        $this->warnings = [];
        if ($existing = Sale::where('uuid', $data['uuid'])->first()) {
            return $existing;
        }

        try {
            return DB::transaction(fn () => $this->record($data, $by), attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            // Two copies of the same sale arrived together and the other one won.
            return Sale::where('uuid', $data['uuid'])->first() ?? throw $e;
        }
    }

    private function record(array $data, User $by): Sale
    {
        $offline = (bool) ($data['offline'] ?? false);
        $ingredients = [];
        $lines = [];
        $notes = [];

        foreach ($data['items'] as $row) {
            $lines[] = $this->line($row, $offline, $ingredients, $notes);
        }

        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        $discount = $this->discount($subtotal, $data['discount_type'] ?? null, (float) ($data['discount_value'] ?? 0));
        $total = round($subtotal - $discount, 2);
        $expected = $data['expected_total'] ?? null;

        if ($expected !== null && abs($expected - $total) >= 0.01) {
            if (! $offline) {
                throw new PricesChanged($total);
            }
            $notes[] = "The device showed a total of Rs $expected.";
        }

        $received = $data['payment_method'] === 'cash' ? (float) ($data['amount_received'] ?? $total) : $total;
        if ($received < $total) {
            if (! $offline) {
                throw ValidationException::withMessages(['amount_received' => 'The cash received is less than the bill.']);
            }
            $notes[] = 'Cash received was less than the bill.';
        }

        $locked = $this->stock->lock(array_keys($ingredients));
        $this->checkShortage($ingredients, $locked, $offline);

        // Whoever took the money owns the sale, even when a colleague's login syncs it later.
        $cashier = $offline && isset($data['cashier_id']) ? User::find($data['cashier_id']) : null;
        $cashier = $cashier?->allows('sales.create') ? $cashier : $by;
        $soldAt = $offline && isset($data['sold_at'])
            ? Carbon::parse($data['sold_at'])->setTimezone(config('app.timezone'))->min(now())
            : now();

        $sale = Sale::create([
            'uuid' => $data['uuid'],
            'offline_ref' => $offline ? ($data['offline_ref'] ?? null) : null,
            'user_id' => $cashier->id,
            'synced_by' => $offline ? $by->id : null,
            'order_type' => $data['order_type'] ?? 'takeaway',
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'note' => $data['note'] ?? null,
            'subtotal' => $subtotal,
            'discount_type' => $discount > 0 ? $data['discount_type'] : null,
            'discount_value' => $discount > 0 ? $data['discount_value'] : 0,
            'discount_amount' => $discount,
            'total' => $total,
            'cost_total' => round(array_sum(array_map(fn ($l) => $l['unit_cost'] * $l['quantity'], $lines)), 2),
            'payment_method' => $data['payment_method'],
            'payment_reference' => $data['payment_reference'] ?? null,
            'amount_received' => $received,
            'change_due' => max(0, round($received - $total, 2)),
            'review_note' => $notes ? mb_substr(implode(' ', $notes), 0, 500) : null,
            'sold_at' => $soldAt,
            'business_date' => Setting::businessDate($soldAt),
        ]);
        $sale->update(['invoice_no' => Setting::read('invoice_prefix').str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT)]);
        $sale->items()->createMany($lines);

        foreach ($locked as $id => $item) {
            $this->stock->move($item, 'sale', -$ingredients[$id], reference: $sale, note: $sale->invoice_no, userId: $cashier->id, at: $soldAt);
        }

        return $sale;
    }

    /** Price one bill line and add its ingredients to the running total. */
    private function line(array $row, bool $offline, array &$ingredients, array &$notes): array
    {
        $isDeal = $row['type'] === 'deal';
        $model = $isDeal
            ? Deal::withTrashed()->with('items.variant.product', 'items.variant.recipe.inventoryItem')->find($row['id'])
            : ProductVariant::withTrashed()->with('product.extras', 'recipe.inventoryItem')->find($row['id']);
        if (! $model) {
            throw ValidationException::withMessages(['items' => 'One of the items on this bill does not exist.']);
        }

        $name = $isDeal ? $model->name : $model->label();
        $quantity = (int) $row['quantity'];
        $available = $isDeal
            ? $model->canSell()
            : ! $model->trashed() && ! $model->product->trashed() && $model->product->is_available;
        if (! $available && ! $offline) {
            throw ValidationException::withMessages(['items' => "$name is not available. Remove it from the bill."]);
        }

        $price = $model->price;
        $cost = $this->recipes->cost($model);
        $this->recipes->add($ingredients, $this->recipes->ingredients($model), $quantity);

        $extras = [];
        foreach ($isDeal ? [] : ($row['extras'] ?? []) as $chosen) {
            $extra = Extra::withTrashed()->with('recipe.inventoryItem')->find($chosen['id']);
            $linked = $extra && ! $extra->trashed() && $extra->is_available && $model->product->extras->contains($extra->id);
            if (! $extra || (! $linked && ! $offline)) {
                throw ValidationException::withMessages(['items' => "An extra chosen for $name is not available."]);
            }
            $count = (int) ($chosen['quantity'] ?? 1);
            $price += $extra->price * $count;
            $cost += $this->recipes->cost($extra) * $count;
            $this->recipes->add($ingredients, $this->recipes->ingredients($extra), $quantity * $count);
            $extras[] = ['id' => $extra->id, 'name' => $extra->name, 'price' => $extra->price, 'quantity' => $count];
        }

        // An offline bill was already paid, so the price on that bill stands.
        if ($offline && isset($row['unit_price']) && abs($row['unit_price'] - $price) >= 0.01) {
            $notes[] = "$name was sold at Rs {$row['unit_price']}; the menu price is Rs $price.";
            $price = (float) $row['unit_price'];
        }

        return [
            'product_variant_id' => $isDeal ? null : $model->id,
            'deal_id' => $isDeal ? $model->id : null,
            'name' => $name,
            'quantity' => $quantity,
            'unit_price' => round($price, 2),
            'unit_cost' => round($cost, 4),
            'line_total' => round($price * $quantity, 2),
            'extras' => $extras ?: null,
            'contents' => $isDeal
                ? $model->items->map(fn ($i) => ['variant_id' => $i->product_variant_id, 'name' => $i->variant->label(), 'quantity' => $i->quantity])->all()
                : null,
        ];
    }

    /** Discounts are whole rupees and never exceed the bill. Mirrored in resources/js/lib/cart.js. */
    public function discount(float $subtotal, ?string $type, float $value): float
    {
        $amount = match ($type) {
            'percent' => $subtotal * min($value, 100) / 100,
            'fixed' => $value,
            default => 0,
        };

        // Spelled out rather than round(), so PHP and JavaScript agree on every half rupee.
        return min(floor($amount + 0.5 + 1e-9), $subtotal);
    }

    private function checkShortage(array $ingredients, $locked, bool $offline): void
    {
        foreach ($ingredients as $id => $needed) {
            $item = $locked[$id];
            if ($item->stock < $needed) {
                $this->warnings[] = "{$item->name}: needs ".Units::format($needed, $item->unit).', '.Units::format($item->stock, $item->unit).' on record';
            }
        }
        if ($this->warnings && ! $offline && Setting::read('block_short_stock')) {
            throw ValidationException::withMessages(['stock' => $this->warnings]);
        }
    }

    /** Cancel once. Stock is put back from the recorded movements, not from today's recipe. */
    public function cancel(Sale $sale, User $by, string $reason, bool $foodMade): Sale
    {
        return DB::transaction(function () use ($sale, $by, $reason, $foodMade) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);
            if ($sale->status === 'cancelled') {
                throw ValidationException::withMessages(['sale' => 'This sale is already cancelled.']);
            }
            $sale->update([
                'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by->id,
                'cancel_reason' => $reason, 'food_made' => $foodMade,
            ]);

            $deducted = StockMovement::where(['reference_type' => $sale->getMorphClass(), 'reference_id' => $sale->id, 'type' => 'sale'])
                ->get()->keyBy('inventory_item_id');
            foreach ($this->stock->lock($deducted->keys()->all()) as $id => $item) {
                $move = $deducted[$id];
                $this->stock->move($item, 'sale_cancelled', -$move->quantity, $move->unit_cost, $sale, $sale->invoice_no, $by->id);
                if ($foodMade) {
                    $this->stock->move($item, 'wastage', $move->quantity, $move->unit_cost, $sale, "{$sale->invoice_no} cancelled after cooking", $by->id);
                }
            }
            ActivityLog::record('sale.cancelled', "Cancelled {$sale->invoice_no} (Rs {$sale->total}): $reason", $sale, $by);

            return $sale;
        }, attempts: 3);
    }
}
