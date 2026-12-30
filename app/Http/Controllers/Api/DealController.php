<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Deal;
use App\Services\RecipeService;
use App\Support\Images;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DealController extends Controller
{
    private const WITH = ['items.variant.product', 'items.variant.recipe.inventoryItem', 'items.options'];

    public function __construct(private RecipeService $recipes) {}

    public function index()
    {
        return ['data' => Deal::with(self::WITH)->orderBy('name')->get()->map(fn ($d) => $this->present($d))];
    }

    public function store(Request $request)
    {
        return response()->json(['data' => $this->save(new Deal, $request)], 201);
    }

    public function update(Request $request, Deal $deal)
    {
        return ['data' => $this->save($deal, $request)];
    }

    public function destroy(Deal $deal)
    {
        $deal->delete();
        ActivityLog::record('deal.deleted', "Deleted deal {$deal->name}", $deal);

        return response()->noContent();
    }

    public function image(Request $request, Deal $deal)
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192']);
        $deal->update(['image_path' => Images::store($request->file('image'), $deal->image_path)]);

        return ['image' => CatalogController::image($deal->image_path)];
    }

    private function save(Deal $deal, Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'price' => 'required|numeric|min:0|max:9999999',
            'is_available' => 'boolean',
            'items' => 'required|array|min:1|max:30',
            'items.*.product_variant_id' => ['required', 'integer', 'distinct', Rule::exists('product_variants', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => 'required|integer|min:1|max:100',
            'items.*.label' => 'nullable|string|max:100',
            'items.*.options' => 'nullable|array|max:100',
            'items.*.options.*' => ['integer', Rule::exists('product_variants', 'id')->whereNull('deleted_at')],
        ]);
        DB::transaction(function () use ($deal, $data) {
            $isNew = ! $deal->exists;
            $deal->fill(collect($data)->except('items')->all())->save();
            $deal->items()->delete();
            foreach ($data['items'] as $i) {
                $options = $i['options'] ?? [];
                $deal->items()->create(['product_variant_id' => $i['product_variant_id'], 'quantity' => $i['quantity'], 'label' => $options ? ($i['label'] ?? null) ?: 'Your choice' : null])
                    // The usual one is always among the choices.
                    ->options()->sync($options ? array_unique([...$options, $i['product_variant_id']]) : []);
            }
            ActivityLog::record($isNew ? 'deal.created' : 'deal.updated', ($isNew ? 'Added' : 'Updated')." deal {$deal->name} at Rs {$deal->price}", $deal);
        });

        return $this->present($deal->refresh()->load(self::WITH));
    }

    private function present(Deal $deal): array
    {
        $cost = round($this->recipes->cost($deal), 2);

        return [
            ...$deal->only('id', 'name', 'description', 'price', 'is_available'),
            'image' => CatalogController::image($deal->image_path),
            'cost' => $cost,
            'profit' => round($deal->price - $cost, 2),
            'separate_price' => $deal->items->sum(fn ($i) => $i->variant->price * $i->quantity),
            'items' => $deal->items->map(fn ($i) => ['product_variant_id' => $i->product_variant_id, 'quantity' => $i->quantity, 'name' => $i->options->isEmpty() ? $i->variant->label() : $i->label, 'label' => $i->label, 'options' => $i->options->pluck('id')]),
        ];
    }
}
