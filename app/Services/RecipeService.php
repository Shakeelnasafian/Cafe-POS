<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\Extra;
use App\Models\ProductVariant;

/** Turns menu items into ingredients and cost. Relations: recipe.inventoryItem, items.variant.recipe.inventoryItem. */
class RecipeService
{
    /** @return array<int, float> inventory item id => base quantity for one unit */
    public function ingredients(ProductVariant|Extra|Deal $model): array
    {
        $totals = [];
        if ($model instanceof Deal) {
            foreach ($model->items as $line) {
                $this->add($totals, $this->ingredients($line->variant), $line->quantity);
            }

            return $totals;
        }
        foreach ($model->recipe as $row) {
            $totals[$row->inventory_item_id] = $row->quantity;
        }

        return $totals;
    }

    /** @param array<int, float> $totals */
    public function add(array &$totals, array $ingredients, float $times): void
    {
        foreach ($ingredients as $id => $quantity) {
            $totals[$id] = round(($totals[$id] ?? 0) + $quantity * $times, 3);
        }
    }

    /** Recipe cost at current average prices; items without a recipe use their purchase price. */
    public function cost(ProductVariant|Extra|Deal $model): float
    {
        if ($model instanceof Deal) {
            return round($model->items->sum(fn ($line) => $this->cost($line->variant) * $line->quantity), 4);
        }
        if ($model->recipe->isEmpty()) {
            return (float) ($model->purchase_price ?? 0);
        }

        return round($model->recipe->sum(fn ($row) => $row->quantity * $row->inventoryItem->average_cost), 4);
    }
}
