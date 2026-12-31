<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\DeliveryArea;
use App\Models\Extra;
use App\Models\InventoryItem;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RecipeItem;
use App\Models\Sale;
use App\Models\Setting;
use App\Services\RecipeService;
use App\Services\StockService;
use Database\Seeders\WatanMenuSeeder;
use Illuminate\Support\Str;
use Tests\TestCase;

class WatanMenuTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(WatanMenuSeeder::class);
    }

    private function find(string $product, string $size = 'Regular'): ProductVariant
    {
        return Product::where('name', $product)->sole()->variants()->where('name', $size)->sole();
    }

    private function sell(array $line)
    {
        return $this->postJson('/api/v1/sales', $this->salePayload([$line + ['quantity' => 1]]));
    }

    public function test_the_printed_menu_is_loaded_once(): void
    {
        $this->assertSame([650.0, 950.0, 1200.0, 1750.0], Product::where('name', 'Watan Special Pizza')->sole()->variants->pluck('price')->all());
        $this->assertSame(['Large', 'XL'], Product::where('name', 'Crown Crust Pizza')->sole()->variants->pluck('name')->all());
        $this->assertSame(19, Deal::count());
        $this->assertSame(3400.0, Deal::where('name', '5 Person Meal')->sole()->price);
        $this->assertEquals(800, Setting::read('free_delivery_from'));
        $this->assertSame([100.0, 150.0, 200.0, 250.0], DeliveryArea::orderBy('km')->get()->map->charge(0)->all());
        $this->assertSame(['12:00', '00:00'], [Setting::read('online_opens'), Setting::read('online_closes')]);
        $this->assertSame('18:00', Setting::read('night_starts'));
        // Everything that can be sold has a recipe, each marked as a guess until the kitchen checks it.
        $this->assertSame([], ProductVariant::doesntHave('recipe')->with('product')->get()->map->label()->all());
        $this->assertSame(0, ProductVariant::where('recipe_is_estimate', false)->count());
        $count = Product::count();
        $this->seed(WatanMenuSeeder::class);
        $this->assertSame($count, Product::count());
    }

    public function test_everything_on_the_menu_has_a_photo_until_the_owner_adds_one(): void
    {
        $menu = fn () => $this->getJson('/api/v1/shop')->assertOk()->json();
        foreach ($menu()['products'] as $product) {
            $this->assertStringStartsWith('/photos/', (string) $product['image'], $product['name']);
        }
        foreach ($menu()['deals'] as $deal) {
            $photos = array_column($deal['contents'], 'image');
            $this->assertCount(count($deal['contents']), array_unique(array_filter($photos)), $deal['name']);
        }
        Product::where('name', 'Zinger Burger')->sole()->update(['image_path' => 'menu/own.webp']);
        $this->assertStringEndsWith('/storage/menu/own.webp', collect($menu()['products'])->firstWhere('name', 'Zinger Burger')['image']);
        $this->assertStringEndsWith('/storage/menu/own.webp', collect($menu()['deals'])->firstWhere('name', 'Zee Meal')['contents'][0]['image']);
        // A dish the app has no photo for.
        Product::where('name', 'Zinger Burger')->sole()->update(['image_path' => null, 'name' => 'Something New']);
        $this->assertNull(collect($menu()['products'])->firstWhere('name', 'Something New')['image']);
    }

    public function test_the_chosen_flavour_is_what_leaves_the_stock(): void
    {
        $this->actAs('cashier');
        $deal = Deal::where('name', 'Deal 8')->sole();
        $menu = collect($this->getJson('/api/v1/catalog')->json('deals'))->firstWhere('name', 'Deal 8');
        $this->assertSame([[2, 'Medium Pizza'], [1, 'Small Pizza']], array_map(fn ($c) => [$c['quantity'], $c['label']], $menu['choices']));

        $tikkaM = $this->find('Chicken Tikka Pizza', 'Medium');
        $cheeseM = $this->find('Cheese Lover Pizza', 'Medium');
        $cheeseS = $this->find('Cheese Lover Pizza', 'Small');
        $line = ['type' => 'deal', 'id' => $deal->id, 'choices' => [[$tikkaM->id, $cheeseM->id], [$cheeseS->id]]];

        $this->sell(['choices' => null] + $line)->assertUnprocessable();
        $this->sell(['choices' => [[$tikkaM->id], [$cheeseS->id]]] + $line)->assertUnprocessable();
        $this->sell(['choices' => [[$tikkaM->id, $this->find('Bihari Pizza', 'Medium')->id], [$cheeseS->id]]] + $line)->assertUnprocessable();
        $this->sell($line)->assertCreated()->assertJsonPath('data.total', 2300);

        $expected = [];
        foreach ([$tikkaM, $cheeseM, $cheeseS, $this->find('Soft Drink', '1.5 Liter')] as $v) {
            app(RecipeService::class)->add($expected, $v->recipe->pluck('quantity', 'inventory_item_id')->all(), 1);
        }
        foreach ($expected as $id => $quantity) {
            $this->assertSame(-$quantity, InventoryItem::find($id)->stock);
        }
        $this->assertContains('Chicken Tikka Pizza (Medium)', array_column(Sale::sole()->items[0]->contents, 'name'));
    }

    public function test_an_online_deal_keeps_its_flavours_when_accepted(): void
    {
        Setting::write(['online_enabled' => true, 'online_opens' => '00:00', 'online_closes' => '00:00']);
        $spicy = $this->find('Hot & Spicy Pizza', 'Small');
        $this->postJson('/api/v1/shop/orders', [
            'uuid' => (string) Str::uuid(), 'type' => 'pickup', 'customer_name' => 'Ali', 'customer_phone' => '03001234567',
            'items' => [['type' => 'deal', 'id' => Deal::where('name', 'Deal 1')->sole()->id, 'quantity' => 1, 'choices' => [[$spicy->id]]]],
        ])->assertCreated()->assertJsonPath('data.total', 850);
        $this->actAs('cashier');
        $this->postJson('/api/v1/orders/'.OnlineOrder::sole()->id.'/accept')->assertOk();
        $this->assertContains('Hot & Spicy Pizza (Small)', array_column(Sale::sole()->items[0]->contents, 'name'));
    }

    public function test_starting_costs_are_estimates_until_the_cafe_buys_or_corrects_them(): void
    {
        $this->assertSame([], InventoryItem::where('average_cost', 0)->pluck('name')->all());
        foreach (ProductVariant::with('product', 'recipe.inventoryItem')->where('price', '>', 0)->get() as $variant) {
            $this->assertGreaterThan(0, $variant->price - app(RecipeService::class)->cost($variant), "{$variant->label()} would lose money");
        }
        $this->actAs('manager');
        $cheese = InventoryItem::where('name', 'Pizza Cheese')->sole();
        $row = $this->getJson("/api/v1/inventory/{$cheese->id}")->assertJsonPath('data.cost_is_estimate', true)->json('data');

        // Changing something else leaves the price an estimate; changing the price confirms it.
        $this->putJson("/api/v1/inventory/{$cheese->id}", ['low_stock_level' => 9] + $row)->assertOk()->assertJsonPath('data.cost_is_estimate', true);
        $this->putJson("/api/v1/inventory/{$cheese->id}", ['average_cost' => 1500] + $row)->assertOk()
            ->assertJsonPath('data.cost_is_estimate', false)->assertJsonPath('data.average_cost', 1500);

        // The first real price replaces the guess instead of being averaged with it.
        $oil = InventoryItem::where('name', 'Cooking Oil')->sole();
        app(StockService::class)->move($oil, 'count', 1000);
        app(StockService::class)->move($oil, 'purchase', 1000, 0.5);
        $this->assertSame([0.5, false], [$oil->fresh()->average_cost, $oil->fresh()->cost_is_estimate]);
        app(StockService::class)->move($oil->fresh(), 'purchase', 2000, 1.0);
        $this->assertSame(0.75, $oil->fresh()->average_cost);
    }

    public function test_topping_price_follows_the_pizza_size(): void
    {
        $this->actAs('cashier');
        $large = $this->find('Fajita Pizza', 'Large');
        $topping = fn ($size) => Extra::where('for_size', $size)->sole()->id;
        $this->sell(['type' => 'product', 'id' => $large->id, 'extras' => [['id' => $topping('Large'), 'quantity' => 1]]])->assertCreated()->assertJsonPath('data.total', 1300);
        $this->sell(['type' => 'product', 'id' => $large->id, 'extras' => [['id' => $topping('Small'), 'quantity' => 1]]])->assertUnprocessable();
    }

    public function test_items_without_a_price_are_sold_only_inside_deals(): void
    {
        $this->actAs('cashier');
        $products = collect($this->getJson('/api/v1/catalog')->json('products'))->keyBy('name');
        $this->assertEquals(['Regular' => 80, 'Can' => 120, '1 Liter' => 150, '1.5 Liter' => 200, '2 Liter' => 220], array_column($products['Soft Drink']['variants'], 'price', 'name'));
        $this->assertFalse($products->has('Small Roll'));
        $this->sell(['type' => 'product', 'id' => $this->find('Small Roll', '1 piece')->id])->assertUnprocessable();
        $this->sell(['type' => 'deal', 'id' => Deal::where('name', 'Zee Meal')->sole()->id])->assertCreated()->assertJsonPath('data.total', 550);
    }

    public function test_saving_a_recipe_confirms_it(): void
    {
        $this->actAs('manager');
        $burger = $this->find('Zinger Burger');
        $row = RecipeItem::where(['recipeable_type' => 'variant', 'recipeable_id' => $burger->id])->first();
        $this->putJson("/api/v1/recipes/variant/{$burger->id}", ['items' => [['inventory_item_id' => $row->inventory_item_id, 'quantity' => 120]]])
            ->assertOk()->assertJsonPath('data.is_estimate', false);
    }

    public function test_editing_a_deal_keeps_its_choices(): void
    {
        $this->actAs('manager');
        $deal = collect($this->getJson('/api/v1/deals')->json('data'))->firstWhere('name', 'Deal 1');
        $this->putJson("/api/v1/deals/{$deal['id']}", ['price' => 900] + $deal)->assertOk()
            ->assertJsonPath('data.items.0.label', 'Small Pizza')->assertJsonCount(3, 'data.items.0.options');
    }
}
