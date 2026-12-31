<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DealItem;
use App\Models\Product;
use App\Services\RecipeService;
use App\Support\Images;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function __construct(private RecipeService $recipes) {}

    public function index()
    {
        return ['data' => Product::with('category', 'extras:id,name,for_size', 'variants.recipe.inventoryItem')->orderBy('name')->get()->map(fn ($p) => $this->present($p))];
    }

    public function store(Request $request)
    {
        return response()->json(['data' => $this->save(new Product, $request)], 201);
    }

    public function update(Request $request, Product $product)
    {
        return ['data' => $this->save($product, $request)];
    }

    public function destroy(Product $product)
    {
        $this->refuseIfInDeal($product->variants()->pluck('id')->all());
        $product->delete();
        ActivityLog::record('product.deleted', "Deleted product {$product->name}", $product);

        return response()->noContent();
    }

    public function image(Request $request, Product $product)
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192']);
        $product->update(['image_path' => Images::store($request->file('image'), $product->image_path)]);

        return ['image' => CatalogController::image($product->image_path)];
    }

    private function save(Product $product, Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'category_id' => 'required|exists:categories,id',
            'description' => 'nullable|string|max:1000',
            'is_available' => 'boolean',
            'extras' => 'array',
            'extras.*' => 'integer|exists:extras,id',
            'variants' => 'required|array|min:1|max:20',
            'variants.*.id' => 'nullable|integer',
            'variants.*.name' => 'required|string|max:60|distinct:ignore_case',
            'variants.*.price' => 'required|numeric|min:0|max:9999999',
            'variants.*.purchase_price' => 'nullable|numeric|min:0|max:9999999',
        ]);

        DB::transaction(function () use ($product, $data) {
            $isNew = ! $product->exists;
            $product->fill(collect($data)->only('name', 'category_id', 'description', 'is_available')->all())->save();
            $product->extras()->sync($data['extras'] ?? []);

            $before = $product->variants()->get()->keyBy('id');
            $kept = [];
            foreach (array_values($data['variants']) as $sort => $row) {
                $values = ['name' => $row['name'], 'price' => $row['price'], 'purchase_price' => $row['purchase_price'] ?? 0, 'sort' => $sort];
                if ($old = $before->get($row['id'] ?? 0)) {
                    if ($old->price != $row['price']) {
                        ActivityLog::record('product.price', "{$product->name} {$row['name']}: Rs {$old->price} to Rs {$row['price']}", $product);
                    }
                    $old->update($values);
                    $kept[] = $old->id;
                } else {
                    $kept[] = $product->variants()->create($values)->id;
                }
            }
            $removed = $before->keys()->diff($kept)->all();
            $this->refuseIfInDeal($removed);
            $product->variants()->whereIn('id', $removed)->delete();
            ActivityLog::record($isNew ? 'product.created' : 'product.updated', ($isNew ? 'Added' : 'Updated')." product {$product->name}", $product);
        });

        return $this->present($product->refresh()->load('category', 'extras:id,name,for_size', 'variants.recipe.inventoryItem'));
    }

    private function refuseIfInDeal(array $variantIds): void
    {
        $deals = DealItem::whereIn('product_variant_id', $variantIds)->join('deals', 'deals.id', '=', 'deal_id')
            ->whereNull('deals.deleted_at')->distinct()->pluck('deals.name');
        if ($deals->isNotEmpty()) {
            throw ValidationException::withMessages(['variants' => 'Still used in: '.$deals->join(', ').'. Remove it from those deals first.']);
        }
    }

    private function present(Product $product): array
    {
        return [
            ...$product->only('id', 'name', 'description', 'category_id', 'is_available'),
            'category' => $product->category->name,
            'image' => CatalogController::image($product->image_path, $product->name),
            'extras' => $product->extras->pluck('id'),
            'variants' => $product->variants->map(fn ($v) => [
                ...$v->only('id', 'name', 'price', 'purchase_price', 'recipe_is_estimate'),
                'cost' => $cost = round($this->recipes->cost($v), 2),
                'profit' => round($v->price - $cost, 2),
                'has_recipe' => $v->recipe->isNotEmpty(),
            ]),
        ];
    }
}
