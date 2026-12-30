<?php

namespace Tests;

use App\Models\Category;
use App\Models\Deal;
use App\Models\InventoryItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\StockService;
use App\Support\Units;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function user(string $role = 'admin'): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.Str::random(4), 'password' => 'password123', 'role' => $role]);
    }

    protected function actAs(string $role): User
    {
        return tap($this->user($role), fn ($user) => Sanctum::actingAs($user));
    }

    /** @param float $cost price per whole unit (per KG, per bottle) */
    protected function item(string $name, string $unit, float $stock, float $cost = 0, string $category = 'ingredient'): InventoryItem
    {
        $item = InventoryItem::create(compact('name', 'unit', 'category'));
        if ($stock > 0) {
            app(StockService::class)->opening($item, Units::toBase($stock, $unit), $cost / Units::factor($unit));
        }

        return $item->refresh();
    }

    /** @param array<int, float> $recipe inventory item id => base quantity */
    protected function variant(string $name, float $price, array $recipe = [], float $purchasePrice = 0): ProductVariant
    {
        $category = Category::firstOrCreate(['name' => 'Menu']);
        $variant = $category->products()->create(['name' => $name])->variants()
            ->create(['name' => 'Regular', 'price' => $price, 'purchase_price' => $purchasePrice]);
        foreach ($recipe as $id => $quantity) {
            $variant->recipe()->create(['inventory_item_id' => $id, 'quantity' => $quantity]);
        }

        return $variant;
    }

    /** @param array<int, int> $contents variant id => quantity */
    protected function deal(string $name, float $price, array $contents): Deal
    {
        $deal = Deal::create(compact('name', 'price'));
        foreach ($contents as $id => $quantity) {
            $deal->items()->create(['product_variant_id' => $id, 'quantity' => $quantity]);
        }

        return $deal;
    }

    protected function salePayload(array $items, array $extra = []): array
    {
        return $extra + ['uuid' => (string) Str::uuid(), 'payment_method' => 'cash', 'items' => $items];
    }
}
