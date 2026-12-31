<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Deal;
use App\Models\DealItem;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Everything a till needs to sell, in one response it can keep for offline use. Never includes costs. */
class CatalogController extends Controller
{
    public function __invoke()
    {
        return self::menu() + ['settings' => Setting::values()];
    }

    /** What is on sale now. Shared with the public shop, so it holds prices only. */
    public static function menu(): array
    {
        $products = Product::with('variants', 'extras')->where('is_available', true)->orderBy('id')->get()
            ->each(fn ($p) => $p->setRelation('variants', $p->variants->where('price', '>', 0)->values()))
            ->filter(fn ($p) => $p->variants->isNotEmpty())->values();

        return [
            'categories' => Category::orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'products' => $products->map(fn ($p) => [
                'id' => $p->id, 'category_id' => $p->category_id, 'name' => $p->name, 'description' => $p->description, 'image' => self::image($p->image_path, $p->name),
                'variants' => $p->variants->map->only('id', 'name', 'price'),
                'extras' => $p->extras->where('is_available', true)->values()->map->only('id', 'name', 'price', 'for_size'),
            ]),
            'deals' => Deal::with('items.variant.product', 'items.options.product')->where('is_available', true)->orderBy('id')->get()->filter->canSell()->values()->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->name, 'price' => $d->price, 'description' => $d->description, 'image' => self::image($d->image_path),
                'contents' => $d->items->values()->map(fn ($i, $n) => ['name' => $i->options->isEmpty() ? $i->variant->dealLabel() : $i->label, 'quantity' => $i->quantity, 'choice' => $i->options->isNotEmpty(), 'image' => self::dealItemImage($i, $d->id + $n)]),
                'choices' => $d->items->filter(fn ($i) => $i->options->isNotEmpty())->values()->map(fn ($i) => [
                    'label' => $i->label, 'quantity' => $i->quantity,
                    'options' => $i->options->filter->canSell(true)->sortBy('product.name')->values()->map(fn ($v) => ['id' => $v->id, 'name' => $v->product->name, 'full_name' => $v->label()]),
                ]),
            ]),
        ];
    }

    /** A choice of flavours shows one of them, varied so that deals do not all look the same. */
    private static function dealItemImage(DealItem $item, int $position): ?string
    {
        $product = $item->options->isEmpty() ? $item->variant->product : $item->options->values()[$position % $item->options->count()]->product;

        return $product ? self::image($product->image_path, $product->name) : null;
    }

    /** The owner's own picture, or else the photo that comes with the app for a dish of this name. */
    public static function image(?string $path, string $name = ''): ?string
    {
        if ($path) {
            return Storage::disk('public')->url($path);
        }
        $photo = 'photos/'.Str::slug($name).'.webp';

        return $name !== '' && is_file(public_path($photo)) ? '/'.$photo.'?v='.filemtime(public_path($photo)) : null;
    }
}
