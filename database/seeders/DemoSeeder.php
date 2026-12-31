<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Extra;
use App\Models\InventoryItem;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\StockService;
use App\Support\Units;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/** A sample cafe with two weeks of trading, for trying the system out. Never run it on a live shop. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || User::exists()) {
            throw new RuntimeException('Demo data only goes into an empty, non-production database.');
        }
        $this->call(DatabaseSeeder::class);
        mt_srand(7);
        Carbon::setTestNow($start = now()->subDays(14)->setTime(11, 0));

        $users = [];
        foreach (['admin' => 'Owner', 'manager' => 'Manager', 'cashier' => 'Cashier', 'inventory_manager' => 'Store keeper'] as $role => $name) {
            $users[$role] = User::create(['name' => $name, 'username' => $role === 'inventory_manager' ? 'store' : $role, 'password' => 'demo1234', 'role' => $role]);
        }
        auth()->setUser($users['admin']);
        Setting::write(['business_name' => 'Demo Cafe', 'business_address' => 'Main Boulevard, Lahore', 'business_phone' => '0300 0000000']);

        // name => [category, unit, opening stock, price per unit, low level]
        $stock = [
            'Boneless Chicken' => ['chicken', 'kg', 60, 950, 5], 'Zinger Chicken' => ['chicken', 'kg', 55, 880, 5],
            'Broast Chicken' => ['chicken', 'kg', 45, 720, 5], 'Hot Wings' => ['chicken', 'kg', 40, 640, 5],
            'Burger Bun' => ['ingredient', 'piece', 420, 28, 40], 'Paratha' => ['ingredient', 'piece', 400, 25, 40],
            'Pizza Dough' => ['ingredient', 'kg', 115, 160, 6], 'Mozzarella' => ['ingredient', 'kg', 44, 1700, 3],
            'Pizza Sauce' => ['ingredient', 'litre', 30, 420, 2], 'Potatoes' => ['ingredient', 'kg', 90, 95, 10],
            'Cooking Oil' => ['ingredient', 'litre', 60, 520, 8], 'Mayonnaise' => ['ingredient', 'kg', 16, 560, 2],
            'Garlic Sauce' => ['ingredient', 'litre', 10, 480, 2], 'Lettuce' => ['ingredient', 'kg', 12, 240, 1.5],
            'Regular Drink' => ['beverage', 'bottle', 400, 62, 36], '1.5L Drink' => ['beverage', 'bottle', 140, 165, 12],
            'Food Box' => ['packaging', 'piece', 1300, 14, 100],
        ];
        $items = [];
        foreach ($stock as $name => [$category, $unit, $opening, $price, $low]) {
            $items[$name] = InventoryItem::updateOrCreate(['name' => $name], ['category' => $category, 'unit' => $unit, 'low_stock_level' => Units::toBase($low, $unit)]);
            app(StockService::class)->opening($items[$name], Units::toBase($opening, $unit), $price / Units::factor($unit));
        }

        // category => product => size => [price, recipe in base units]
        $pizza = fn ($dough, $cheese, $chicken) => ['Pizza Dough' => $dough, 'Mozzarella' => $cheese, 'Boneless Chicken' => $chicken, 'Pizza Sauce' => $dough / 4, 'Food Box' => 1];
        $menu = [
            'Pizza' => [
                'Chicken Tikka Pizza' => ['Small' => [650, $pizza(180, 70, 70)], 'Medium' => [1150, $pizza(300, 120, 120)], 'Large' => [1650, $pizza(450, 180, 180)]],
                'Chicken Fajita Pizza' => ['Small' => [680, $pizza(180, 75, 70)], 'Medium' => [1190, $pizza(300, 125, 120)], 'Large' => [1690, $pizza(450, 190, 180)]],
            ],
            'Rolls' => [
                'Chicken Paratha Roll' => ['Regular' => [280, ['Paratha' => 1, 'Boneless Chicken' => 80, 'Garlic Sauce' => 15]]],
                'Zinger Roll' => ['Regular' => [350, ['Paratha' => 1, 'Zinger Chicken' => 100, 'Mayonnaise' => 20, 'Cooking Oil' => 20]]],
            ],
            'Burgers' => [
                'Zinger Burger' => ['Regular' => [450, ['Zinger Chicken' => 150, 'Burger Bun' => 1, 'Mayonnaise' => 20, 'Lettuce' => 15, 'Cooking Oil' => 25]]],
                'Chicken Burger' => ['Regular' => [350, ['Boneless Chicken' => 100, 'Burger Bun' => 1, 'Mayonnaise' => 20, 'Lettuce' => 15]]],
            ],
            'Chicken' => [
                'Broast' => ['Quarter' => [480, ['Broast Chicken' => 300, 'Cooking Oil' => 40, 'Food Box' => 1]], 'Half' => [900, ['Broast Chicken' => 600, 'Cooking Oil' => 80, 'Food Box' => 1]]],
                'Hot Wings' => ['6 pieces' => [380, ['Hot Wings' => 240, 'Cooking Oil' => 30, 'Food Box' => 1]], '12 pieces' => [700, ['Hot Wings' => 480, 'Cooking Oil' => 60, 'Food Box' => 1]]],
            ],
            'Sides' => [
                'Fries' => ['Regular' => [200, ['Potatoes' => 200, 'Cooking Oil' => 30, 'Food Box' => 1]], 'Large' => [320, ['Potatoes' => 350, 'Cooking Oil' => 50, 'Food Box' => 1]]],
            ],
            'Drinks' => ['Soft Drink' => ['Regular' => [100, ['Regular Drink' => 1]], '1.5 litre' => [220, ['1.5L Drink' => 1]]]],
        ];
        $variants = [];
        foreach (array_keys($menu) as $sort => $category) {
            $group = Category::create(['name' => $category, 'sort' => $sort]);
            foreach ($menu[$category] as $product => $sizes) {
                $model = $group->products()->create(['name' => $product]);
                foreach ($sizes as $size => [$price, $recipe]) {
                    $variant = $model->variants()->create(['name' => $size, 'price' => $price, 'sort' => count($variants)]);
                    $this->recipe($variant, $recipe, $items);
                    $variants["$product/$size"] = $variant;
                }
            }
        }

        $extras = ['Extra cheese' => [120, ['Mozzarella' => 40]], 'Extra patty' => [220, ['Zinger Chicken' => 150]], 'Garlic dip' => [50, ['Garlic Sauce' => 30]]];
        foreach ($extras as $name => [$price, $recipe]) {
            $this->recipe($extras[$name] = Extra::create(compact('name', 'price')), $recipe, $items);
        }
        foreach (Category::whereIn('name', ['Pizza', 'Burgers', 'Rolls'])->with('products')->get() as $group) {
            foreach ($group->products as $product) {
                $product->extras()->attach([$extras['Extra cheese']->id, $group->name === 'Burgers' ? $extras['Extra patty']->id : $extras['Garlic dip']->id]);
            }
        }

        $deals = [];
        foreach ([
            ['Zinger Deal', 650, ['Zinger Burger/Regular' => 1, 'Fries/Regular' => 1, 'Soft Drink/Regular' => 1]],
            ['Roll Combo', 520, ['Chicken Paratha Roll/Regular' => 1, 'Fries/Regular' => 1, 'Soft Drink/Regular' => 1]],
            ['Family Pizza Deal', 2350, ['Chicken Tikka Pizza/Large' => 1, 'Hot Wings/6 pieces' => 1, 'Fries/Large' => 1, 'Soft Drink/1.5 litre' => 1]],
        ] as [$name, $price, $contents]) {
            $deals[] = $deal = Deal::create(compact('name', 'price'));
            foreach ($contents as $key => $quantity) {
                $deal->items()->create(['product_variant_id' => $variants[$key]->id, 'quantity' => $quantity]);
            }
        }
        // The buyer picks the flavour in this one. The browser test sells it.
        $piece = Deal::create(['name' => 'Pick a Pizza Deal', 'price' => 1500])->items()->create(['product_variant_id' => $variants['Chicken Tikka Pizza/Large']->id, 'quantity' => 1, 'label' => 'Large Pizza']);
        $piece->options()->attach([$variants['Chicken Tikka Pizza/Large']->id, $variants['Chicken Fajita Pizza/Large']->id]);

        $farm = Supplier::create(['name' => 'Al-Noor Poultry', 'phone' => '0301 1111111']);
        $sales = app(SaleService::class);
        foreach (range(0, 14) as $day) {
            $date = $start->copy()->addDays($day);
            if ($day === 7) {
                Carbon::setTestNow($date);
                app(PurchaseService::class)->create(['supplier_id' => $farm->id, 'purchase_date' => $date->toDateString(), 'receive' => true, 'paid_amount' => 20000, 'items' => [
                    ['inventory_item_id' => $items['Zinger Chicken']->id, 'quantity' => 30000, 'line_total' => 27600],
                    ['inventory_item_id' => $items['Hot Wings']->id, 'quantity' => 10000, 'line_total' => 6600],
                ]], $users['admin']);
            }
            $orders = mt_rand(16, 24) + ($date->isWeekend() ? 10 : 0);
            foreach (range(1, $orders) as $n) {
                $at = $date->copy()->addMinutes((int) ($n * 720 / $orders));
                if ($at->isAfter(Carbon::createFromTimestamp(time(), $date->timezone))) {
                    break;
                }
                Carbon::setTestNow($at);
                $lines = [];
                foreach (range(1, mt_rand(1, 3)) as $_) {
                    $lines[] = mt_rand(1, 3) === 1
                        ? ['type' => 'deal', 'id' => $deals[array_rand($deals)]->id, 'quantity' => 1]
                        : ['type' => 'product', 'id' => $variants[array_rand($variants)]->id, 'quantity' => mt_rand(1, 2)];
                }
                $sales->create(['uuid' => (string) Str::uuid(), 'items' => $lines, 'payment_method' => ['cash', 'cash', 'cash', 'card', 'easypaisa'][mt_rand(0, 4)]], $users['cashier']);
            }
        }
        foreach ([['Rent', 35000, 12], ['Electricity', 14500, 6], ['Gas', 6200, 5], ['Daily expenses', 1800, 1]] as [$name, $amount, $ago]) {
            Expense::create(['expense_category_id' => ExpenseCategory::where('name', $name)->value('id'), 'amount' => $amount, 'spent_on' => now()->subDays($ago)->toDateString(), 'method' => 'cash', 'user_id' => $users['admin']->id]);
        }
        Carbon::setTestNow();
    }

    private function recipe(ProductVariant|Extra $model, array $recipe, array $items): void
    {
        foreach ($recipe as $name => $quantity) {
            $model->recipe()->create(['inventory_item_id' => $items[$name]->id, 'quantity' => $quantity]);
        }
    }
}
