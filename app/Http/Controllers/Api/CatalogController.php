<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/** Everything a till needs to sell, in one response it can keep for offline use. Never includes costs. */
class CatalogController extends Controller
{
    public function __invoke()
    {
        $products = Product::with('variants', 'extras')->where('is_available', true)->orderBy('name')->get()
            ->filter(fn ($p) => $p->variants->isNotEmpty())->values();

        return [
            'categories' => Category::orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'products' => $products->map(fn ($p) => [
                'id' => $p->id, 'category_id' => $p->category_id, 'name' => $p->name, 'image' => self::image($p->image_path),
                'variants' => $p->variants->map->only('id', 'name', 'price'),
                'extras' => $p->extras->where('is_available', true)->values()->map->only('id', 'name', 'price'),
            ]),
            'deals' => Deal::with('items.variant.product')->where('is_available', true)->orderBy('name')->get()->filter->canSell()->values()->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->name, 'price' => $d->price, 'image' => self::image($d->image_path),
                'contents' => $d->items->map(fn ($i) => ['name' => $i->variant->label(), 'quantity' => $i->quantity]),
            ]),
            'settings' => Setting::values(),
        ];
    }

    public static function image(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
