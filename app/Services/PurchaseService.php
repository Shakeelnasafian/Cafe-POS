<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(private StockService $stock) {}

    /** @param array<string, mixed> $data items: [inventory_item_id, quantity (base), line_total] */
    public function create(array $data, User $by): Purchase
    {
        return DB::transaction(function () use ($data, $by) {
            $purchase = Purchase::create([
                'supplier_id' => $data['supplier_id'],
                'supplier_invoice' => $data['supplier_invoice'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'note' => $data['note'] ?? null,
                'total' => round(array_sum(array_column($data['items'], 'line_total')), 2),
                'user_id' => $by->id,
                'status' => 'ordered',
            ]);
            $purchase->items()->createMany($data['items']);
            ActivityLog::record('purchase.created', "Purchase #{$purchase->id}, Rs {$purchase->total}", $purchase, $by);
            if ($data['receive'] ?? false) {
                $purchase = $this->receive($purchase, $by);
            }
            if (($data['paid_amount'] ?? 0) > 0) {
                $purchase->payments()->create([
                    'supplier_id' => $purchase->supplier_id, 'amount' => $data['paid_amount'], 'method' => $data['payment_method'] ?? 'cash',
                    'paid_on' => $data['purchase_date'], 'user_id' => $by->id,
                ]);
            }

            return $purchase;
        }, attempts: 3);
    }

    /** Add the goods to stock. Works once per purchase. */
    public function receive(Purchase $purchase, User $by): Purchase
    {
        return DB::transaction(function () use ($purchase, $by) {
            $purchase = $this->lockOrdered($purchase);
            $lines = $purchase->items()->get()->groupBy('inventory_item_id');
            foreach ($this->stock->lock($lines->keys()->all()) as $id => $item) {
                $quantity = $lines[$id]->sum('quantity');
                $this->stock->move($item, 'purchase', $quantity, $lines[$id]->sum('line_total') / $quantity, $purchase, "Purchase #{$purchase->id}", $by->id);
            }
            $purchase->update(['status' => 'received', 'received_at' => now()]);
            ActivityLog::record('purchase.received', "Received purchase #{$purchase->id}", $purchase, $by);

            return $purchase;
        }, attempts: 3);
    }

    public function cancel(Purchase $purchase, User $by): Purchase
    {
        return DB::transaction(function () use ($purchase, $by) {
            $purchase = $this->lockOrdered($purchase);
            $purchase->update(['status' => 'cancelled']);
            ActivityLog::record('purchase.cancelled', "Cancelled purchase #{$purchase->id}", $purchase, $by);

            return $purchase;
        });
    }

    private function lockOrdered(Purchase $purchase): Purchase
    {
        $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
        if ($purchase->status !== 'ordered') {
            throw ValidationException::withMessages(['purchase' => "This purchase is already {$purchase->status}."]);
        }

        return $purchase;
    }
}
