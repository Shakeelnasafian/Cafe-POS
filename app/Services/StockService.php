<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\Setting;
use App\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The only place that changes stock. Every change leaves a movement behind. */
class StockService
{
    /**
     * Lock stock rows in a fixed order so simultaneous sales cannot deadlock or overwrite each other.
     *
     * @return Collection<int, InventoryItem> keyed by id
     */
    public function lock(array $ids): Collection
    {
        return InventoryItem::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Apply a signed quantity (base units) to an item locked by the caller's transaction. */
    public function move(
        InventoryItem $item,
        string $type,
        float $quantity,
        ?float $unitCost = null,
        ?Model $reference = null,
        ?string $note = null,
        ?int $userId = null,
        ?CarbonInterface $at = null,
    ): StockMovement {
        $at ??= now();
        $before = $item->stock;
        $item->stock = round($before + $quantity, 3);

        // Bought or opening stock changes the average cost; everything else leaves at that average.
        if ($unitCost !== null && $quantity > 0 && in_array($type, ['opening', 'purchase', 'stock_in'], true)) {
            // The first real price replaces an estimate completely.
            $held = $item->cost_is_estimate ? 0 : max($before, 0);
            $item->cost_is_estimate = false;
            $item->average_cost = round(($held * $item->average_cost + $quantity * $unitCost) / ($held + $quantity), 6);
        }
        $item->save();

        return $item->movements()->create([
            'type' => $type,
            'quantity' => round($quantity, 3),
            'balance_after' => $item->stock,
            'unit_cost' => $unitCost ?? $item->average_cost,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'note' => $note,
            'user_id' => $userId ?? auth()->id(),
            'occurred_at' => $at,
            'business_date' => Setting::businessDate($at),
        ]);
    }

    public function opening(InventoryItem $item, float $quantity, float $unitCost): void
    {
        DB::transaction(fn () => $this->move($this->lock([$item->id])[$item->id], 'opening', $quantity, $unitCost));
    }

    /** Manual stock in, stock out, wastage, or a physical count. $quantity is positive, in base units. */
    public function adjust(InventoryItem $item, string $type, float $quantity, ?string $note, ?float $unitCost = null): StockMovement
    {
        return DB::transaction(function () use ($item, $type, $quantity, $note, $unitCost) {
            $locked = $this->lock([$item->id])[$item->id];
            $change = match ($type) {
                'stock_in' => $quantity,
                'stock_out', 'wastage' => -$quantity,
                'count' => $quantity - $locked->stock,
            };
            if (in_array($type, ['stock_out', 'wastage'], true) && $quantity > $locked->stock) {
                throw ValidationException::withMessages(['quantity' => 'That is more than the stock on record. Do a stock count first.']);
            }

            return $this->move($locked, $type, $change, $unitCost, note: $note);
        });
    }
}
