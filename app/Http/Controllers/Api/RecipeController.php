<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Extra;
use App\Models\ProductVariant;
use App\Services\RecipeService;
use App\Support\Units;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecipeController extends Controller
{
    public function __construct(private RecipeService $recipes) {}

    public function index()
    {
        $variants = ProductVariant::whereHas('product', fn ($q) => $q->whereNull('deleted_at'))->with('product', 'recipe.inventoryItem')->orderBy('product_id')->orderBy('sort')->get();
        $extras = Extra::with('recipe.inventoryItem')->orderBy('name')->get();

        return ['data' => $variants->map(fn ($v) => $this->present('variant', $v))->concat($extras->map(fn ($e) => $this->present('extra', $e)))];
    }

    public function update(Request $request, string $type, int $id)
    {
        $model = $type === 'variant' ? ProductVariant::with('product')->findOrFail($id) : Extra::findOrFail($id);
        $data = $request->validate([
            'items' => 'present|array|max:50',
            'items.*.inventory_item_id' => ['required', 'integer', 'distinct', Rule::exists('inventory_items', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => 'required|numeric|min:0.001|max:9999999',
        ]);
        DB::transaction(function () use ($model, $data) {
            $model->recipe()->delete();
            $model->recipe()->createMany(array_map(fn ($i) => ['inventory_item_id' => $i['inventory_item_id'], 'quantity' => $i['quantity']], $data['items']));
            $model->update(['recipe_is_estimate' => false]);
            ActivityLog::record('recipe.updated', 'Changed recipe of '.($model instanceof Extra ? $model->name : $model->label()), $model);
        });

        return ['data' => $this->present($type, $model->load('recipe.inventoryItem'))];
    }

    private function present(string $type, ProductVariant|Extra $model): array
    {
        $cost = round($this->recipes->cost($model), 2);

        return [
            'type' => $type,
            'id' => $model->id,
            'name' => $type === 'extra' ? $model->name.($model->for_size ? " ({$model->for_size})" : '') : $model->label(),
            'is_estimate' => $model->recipe_is_estimate,
            'price' => $model->price,
            'cost' => $cost,
            'profit' => round($model->price - $cost, 2),
            'items' => $model->recipe->map(fn ($r) => [
                'inventory_item_id' => $r->inventory_item_id,
                'name' => $r->inventoryItem->name,
                'quantity' => $r->quantity,
                'base_unit' => Units::ALL[$r->inventoryItem->unit][0],
                'cost' => round($r->quantity * $r->inventoryItem->average_cost, 2),
            ]),
        ];
    }
}
