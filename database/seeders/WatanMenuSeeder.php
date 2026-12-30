<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Deal;
use App\Models\DeliveryArea;
use App\Models\Extra;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\Units;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Watan Cafe's printed menu. Prices are from the menu. Recipes are typical quantities, marked as estimates in the
 * app until someone from the kitchen saves them. A price of 0 means "only inside deals" (single hot wings, one Bihari roll).
 * Does nothing when the shop already has products.
 */
class WatanMenuSeeder extends Seeder
{
    /** @var array<string, InventoryItem> */
    private array $stock = [];

    /** @var array<string, ProductVariant> "Product/Size" */
    private array $variants = [];

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);
        if (Product::withTrashed()->exists()) {
            return;
        }
        DB::transaction(function () {
            $this->shop();
            $this->stockItems();
            $this->menu();
            $this->extras();
            $this->deals();
        });
    }

    private function shop(): void
    {
        Setting::write([
            'business_name' => 'Watan Cafe',
            'business_address' => 'Shakoor Road, near Jamia Tadrees Ul Quran, Mandani, Charsadda, KPK',
            'business_phone' => '0345 4047738, 0304 5738363',
            'free_delivery_from' => 800,
            'online_opens' => '12:00',
            'online_closes' => '00:00',
        ]);
        // Rs 50 per km comes from the settings. The owner can replace these with real place names.
        foreach (['Up to 2 km from the cafe' => 2, '3 km' => 3, '4 km' => 4, '5 km' => 5] as $name => $km) {
            DeliveryArea::firstOrCreate(['name' => $name], ['km' => $km]);
        }
    }

    private function stockItems(): void
    {
        // name => [category, unit, low level, rough price per unit in Rs, December 2026]
        $items = [
            // From published prices: PBS and market reports for Peshawar where found, otherwise online shops.
            'Boneless Chicken' => ['chicken', 'kg', 5, 750], 'Zinger Chicken' => ['chicken', 'kg', 5, 800], 'Broast Chicken' => ['chicken', 'kg', 5, 520], 'Hot Wings' => ['chicken', 'kg', 5, 600],
            'Pizza Cheese' => ['ingredient', 'kg', 3, 1350], 'Vegetables' => ['ingredient', 'kg', 3, 150], 'Cheese Slice' => ['ingredient', 'piece', 20, 25],
            'Burger Bun' => ['ingredient', 'piece', 30, 33], 'Paratha' => ['ingredient', 'piece', 20, 45], 'Tortilla Wrap' => ['ingredient', 'piece', 20, 48], 'Shawarma Bread' => ['ingredient', 'piece', 20, 30],
            'Mayo and Sauces' => ['ingredient', 'kg', 2, 460], 'Potatoes' => ['ingredient', 'kg', 10, 65], 'Cooking Oil' => ['ingredient', 'litre', 5, 630], 'Nuggets' => ['ingredient', 'piece', 40, 30],
            'Regular Drink' => ['beverage', 'piece', 24, 65], 'Can' => ['beverage', 'piece', 24, 115], '1 Liter Bottle' => ['beverage', 'bottle', 12, 140], '1.5 Liter Bottle' => ['beverage', 'bottle', 12, 175], '2 Liter Bottle' => ['beverage', 'bottle', 6, 209],
            'Small Pizza Box' => ['packaging', 'piece', 20, 20], 'Large Pizza Box' => ['packaging', 'piece', 20, 50], 'XL Pizza Box' => ['packaging', 'piece', 10, 57],
            // No published price found; these are plain guesses. Dough is worked out from flour at Rs 200 per kg.
            'Pizza Dough' => ['ingredient', 'kg', 5, 140], 'Pizza Sauce' => ['ingredient', 'litre', 2, 400], 'Sandwich Bread' => ['ingredient', 'piece', 12, 10], 'Pasta' => ['ingredient', 'kg', 2, 350],
            'Samosa' => ['ingredient', 'piece', 24, 15], 'Small Rolls (for Samosa Deal)' => ['ingredient', 'piece', 24, 15], 'Dip Sauce Cup' => ['ingredient', 'piece', 20, 20],
            // Priced as chicken: with beef near Rs 2,000 per kg, two Bihari rolls for Rs 400 would lose money.
            'Bihari Kabab Meat' => ['ingredient', 'kg', 2, 800],
            'Medium Pizza Box' => ['packaging', 'piece', 20, 35], 'Food Box or Wrapper' => ['packaging', 'piece', 50, 12],
        ];
        foreach ($items as $name => [$category, $unit, $low, $price]) {
            $item = InventoryItem::firstOrCreate(['name' => $name], ['category' => $category, 'unit' => $unit, 'low_stock_level' => Units::toBase($low, $unit)]);
            if (! $item->average_cost) {
                $item->update(['average_cost' => $price / Units::factor($item->unit), 'cost_is_estimate' => true]);
            }
        }
        $this->stock = InventoryItem::all()->keyBy('name')->all();
    }

    private function menu(): void
    {
        $sizes = ['Small', 'Medium', 'Large', 'XL'];
        $flavours = [
            // name => [prices, topping]
            'Watan Special Pizza' => [[650, 950, 1200, 1750], 'Boneless Chicken'],
            'Crown Crust Pizza' => [[null, null, 1300, 1800], 'Boneless Chicken'],
            'Bihari Pizza' => [[750, 1150, 1650, 2250], 'Bihari Kabab Meat'],
            'Super Tikka Pizza' => [[750, 1050, 1500, 2100], 'Boneless Chicken'],
            'Supreme Pizza' => [[650, 950, 1250, 1750], 'Boneless Chicken'],
            'Hot & Spicy Pizza' => [[550, 850, 1100, 1600], 'Boneless Chicken'],
            'Chicken Tikka Pizza' => [[550, 850, 1100, 1600], 'Boneless Chicken'],
            'Fajita Pizza' => [[600, 900, 1150, 1650], 'Boneless Chicken'],
            'Bar B.Q Pizza' => [[600, 900, 1150, 1650], 'Boneless Chicken'],
            'Cheese Lover Pizza' => [[500, 700, 1000, 1400], null],
        ];
        $pizzas = [];
        foreach ($flavours as $name => [$prices, $topping]) {
            foreach ($prices as $i => $price) {
                if ($price === null) {
                    continue;
                }
                $recipe = ['Pizza Dough' => [180, 280, 420, 600][$i], 'Pizza Sauce' => [40, 70, 100, 150][$i], "{$sizes[$i]} Pizza Box" => 1,
                    'Pizza Cheese' => ($topping ? [70, 110, 160, 230] : [100, 160, 230, 320])[$i]];
                if ($topping) {
                    $recipe += [$topping => [60, 100, 150, 210][$i], 'Vegetables' => [30, 50, 80, 110][$i]];
                }
                $pizzas[$name][$sizes[$i]] = [$price, $recipe];
            }
        }

        $box = ['Food Box or Wrapper' => 1];
        $burger = fn (array $filling) => $filling + ['Burger Bun' => 1, 'Mayo and Sauces' => 25, 'Vegetables' => 20] + $box;
        $wrap = fn (string $bread, array $filling) => $filling + [$bread => 1, 'Mayo and Sauces' => 25, 'Vegetables' => 25] + $box;
        $one = fn (int $price, array $recipe) => ['Regular' => [$price, $recipe]];
        $pieces = function (array $prices, string $item, float $each, float $oil) use ($box) {
            $out = [];
            foreach ($prices as $count => $price) {
                $out[$count === 1 ? '1 piece' : "$count pieces"] = [$price, [$item => $each * $count, 'Cooking Oil' => $oil * $count] + $box];
            }

            return $out;
        };
        $fries = fn (int $price, int $grams) => [$price, ['Potatoes' => $grams, 'Cooking Oil' => $grams * 0.15] + $box];

        $menu = [
            'Pizza' => $pizzas,
            'Burgers' => [
                'Zinger Burger' => $one(350, $burger(['Zinger Chicken' => 130, 'Cooking Oil' => 25])),
                'Zinger Cheese Burger' => $one(400, $burger(['Zinger Chicken' => 130, 'Cooking Oil' => 25, 'Cheese Slice' => 1])),
                'Chicken Burger' => $one(250, $burger(['Boneless Chicken' => 80])),
                'Chicken Cheese Burger' => $one(300, $burger(['Boneless Chicken' => 80, 'Cheese Slice' => 1])),
                'Mighty Burger' => $one(600, $burger(['Zinger Chicken' => 260, 'Cooking Oil' => 50])),
                'Mighty Cheese Burger' => $one(650, $burger(['Zinger Chicken' => 260, 'Cooking Oil' => 50, 'Cheese Slice' => 2])),
                'Crispy Burger' => $one(250, $burger(['Zinger Chicken' => 80, 'Cooking Oil' => 20])),
                'Tower Burger' => $one(550, $burger(['Zinger Chicken' => 200, 'Cooking Oil' => 40, 'Cheese Slice' => 1])),
                'Tikka Burger' => $one(300, $burger(['Boneless Chicken' => 100])),
            ],
            'Fried Chicken' => ['Fried Chicken' => $pieces([1 => 250, 2 => 490, 4 => 900, 8 => 1750], 'Broast Chicken', 200, 25)],
            'Rolls' => [
                // The menu sells Bihari rolls in pairs; Deal 6 contains one.
                'Bihari Roll' => ['2 pieces' => [400, $wrap('Paratha', ['Bihari Kabab Meat' => 160]) + []], '1 piece' => [0, $wrap('Paratha', ['Bihari Kabab Meat' => 80])]],
                'Paratha Roll' => $one(300, $wrap('Paratha', ['Boneless Chicken' => 90])),
                'Zinger Roll' => $one(380, $wrap('Paratha', ['Zinger Chicken' => 120, 'Cooking Oil' => 25])),
                'Mix Roll' => $one(400, $wrap('Paratha', ['Boneless Chicken' => 70, 'Zinger Chicken' => 70, 'Cooking Oil' => 15])),
            ],
            'Shawarma' => [
                'Watan Special Shawarma' => $one(200, $wrap('Shawarma Bread', ['Boneless Chicken' => 90])),
                'Chicken Shawarma' => $one(150, $wrap('Shawarma Bread', ['Boneless Chicken' => 60])),
                'Cheese Shawarma' => $one(250, $wrap('Shawarma Bread', ['Boneless Chicken' => 70, 'Cheese Slice' => 1])),
            ],
            'Pizza Fries & Wraps' => [
                'Pizza Fries' => $one(400, ['Potatoes' => 250, 'Cooking Oil' => 38, 'Pizza Cheese' => 70, 'Pizza Sauce' => 30, 'Boneless Chicken' => 40] + $box),
                'Loaded Fries' => $one(350, ['Potatoes' => 250, 'Cooking Oil' => 38, 'Mayo and Sauces' => 50, 'Boneless Chicken' => 50] + $box),
                'Zinger Wrap' => $one(380, $wrap('Tortilla Wrap', ['Zinger Chicken' => 120, 'Cooking Oil' => 25])),
                'Mix Wrap' => $one(400, $wrap('Tortilla Wrap', ['Boneless Chicken' => 70, 'Zinger Chicken' => 70, 'Cooking Oil' => 15])),
                'Afghani Wrap' => $one(300, $wrap('Tortilla Wrap', ['Boneless Chicken' => 90])),
                'Bihari Wrap' => ['2 pieces' => [400, ['Tortilla Wrap' => 2, 'Bihari Kabab Meat' => 160, 'Mayo and Sauces' => 50, 'Vegetables' => 50] + $box]],
            ],
            'Sandwiches' => ['Watan Special Sandwich' => $one(500, ['Sandwich Bread' => 3, 'Boneless Chicken' => 120, 'Cheese Slice' => 1, 'Mayo and Sauces' => 40, 'Vegetables' => 40] + $box)],
            'Pasta' => [
                'Chicken Pasta' => ['Small' => [350, ['Pasta' => 120, 'Boneless Chicken' => 70, 'Mayo and Sauces' => 60, 'Pizza Cheese' => 20] + $box], 'Large' => [700, ['Pasta' => 240, 'Boneless Chicken' => 140, 'Mayo and Sauces' => 120, 'Pizza Cheese' => 40] + $box]],
                'Crunchy Pasta' => ['Small' => [400, ['Pasta' => 120, 'Zinger Chicken' => 80, 'Cooking Oil' => 15, 'Mayo and Sauces' => 60, 'Pizza Cheese' => 20] + $box], 'Large' => [750, ['Pasta' => 240, 'Zinger Chicken' => 160, 'Cooking Oil' => 30, 'Mayo and Sauces' => 120, 'Pizza Cheese' => 40] + $box]],
            ],
            'Fries' => ['Fries' => ['Small' => $fries(100, 120), 'Regular' => $fries(150, 180), 'Large' => $fries(250, 300), 'Family' => $fries(350, 450)]],
            'Snacks' => [
                'Samosa' => $pieces([4 => 100, 12 => 340], 'Samosa', 1, 8),
                'Nuggets' => $pieces([4 => 280, 12 => 800], 'Nuggets', 1, 6),
                // Deals count single wings (4, 8 or 10).
                'Hot Wings' => $pieces([4 => 240, 12 => 700, 1 => 0], 'Hot Wings', 40, 6),
                'Oven Baked Wings' => $pieces([4 => 280, 12 => 800], 'Hot Wings', 40, 1),
                'Dip Sauce' => $one(50, ['Dip Sauce Cup' => 1]),
                'Small Roll' => ['1 piece' => [0, ['Small Rolls (for Samosa Deal)' => 1, 'Cooking Oil' => 8]]],
            ],
            'Drinks' => ['Soft Drink' => ['Regular' => [80, ['Regular Drink' => 1]], 'Can' => [120, ['Can' => 1]], '1 Liter' => [150, ['1 Liter Bottle' => 1]], '1.5 Liter' => [200, ['1.5 Liter Bottle' => 1]], '2 Liter' => [220, ['2 Liter Bottle' => 1]]]],
        ];
        $menu['Rolls']['Bihari Roll']['2 pieces'][1]['Paratha'] = 2;
        // Wings in a deal share one box, so a single wing has none.
        unset($menu['Snacks']['Hot Wings']['1 piece'][1]['Food Box or Wrapper']);

        foreach (array_keys($menu) as $sort => $name) {
            $category = Category::firstOrCreate(['name' => $name], ['sort' => $sort]);
            foreach ($menu[$name] as $product => $options) {
                $model = $category->products()->create(['name' => $product]);
                foreach (array_keys($options) as $order => $size) {
                    [$price, $recipe] = $options[$size];
                    $variant = $model->variants()->create(['name' => $size, 'price' => $price, 'sort' => $order, 'recipe_is_estimate' => true]);
                    $this->recipe($variant, $recipe);
                    $this->variants["$product/$size"] = $variant;
                }
            }
        }
    }

    private function extras(): void
    {
        $pizzas = Category::where('name', 'Pizza')->sole()->products;
        foreach (['Small' => [50, 30], 'Medium' => [100, 50], 'Large' => [150, 80], 'XL' => [200, 110]] as $size => [$price, $grams]) {
            $extra = Extra::create(['name' => 'Extra Topping', 'price' => $price, 'for_size' => $size, 'recipe_is_estimate' => true]);
            $this->recipe($extra, ['Pizza Cheese' => $grams]);
            $extra->products()->attach($pizzas);
        }
        $dip = Extra::create(['name' => 'Dip Sauce', 'price' => 50, 'recipe_is_estimate' => true]);
        $this->recipe($dip, ['Dip Sauce Cup' => 1]);
        $dip->products()->attach($pizzas);
        $dip->products()->attach(Product::whereIn('name', ['Fried Chicken', 'Nuggets', 'Hot Wings', 'Oven Baked Wings', 'Fries'])->get());
    }

    private function deals(): void
    {
        $zinger = 'Zinger Burger/Regular';
        $piece = 'Fried Chicken/1 piece';
        $wing = 'Hot Wings/1 piece';
        $drink = 'Soft Drink/Regular';
        $deals = [
            'Deal 1' => [850, ['Small Pizza' => 1, $piece => 1, $drink => 1]],
            'Deal 2' => [1180, ['Medium Pizza' => 1, $wing => 4, $drink => 2]],
            'Deal 3' => [1800, ['Large Pizza' => 1, $zinger => 2, 'Soft Drink/1 Liter' => 1]],
            'Deal 4' => [2000, ['Medium Pizza' => 1, $zinger => 2, 'Paratha Roll/Regular' => 1, 'Soft Drink/1 Liter' => 1]],
            'Deal 5' => [1750, ['Large Pizza' => 1, $wing => 10, 'Soft Drink/1 Liter' => 1]],
            'Deal 6' => [3000, ['Large Pizza' => 1, $zinger => 4, 'Bihari Roll/1 piece' => 1, 'Soft Drink/1.5 Liter' => 1]],
            'Deal 7' => [1700, ['Large Pizza' => 1, $piece => 2, $drink => 2]],
            'Deal 8' => [2300, ['Medium Pizza' => 2, 'Small Pizza' => 1, 'Soft Drink/1.5 Liter' => 1]],
            'Zee Meal' => [550, [$zinger => 1, 'Fries/Regular' => 1, $drink => 1]],
            'Saving Meal' => [650, [$zinger => 1, $piece => 1, $drink => 1]],
            'Crispy Meal' => [450, ['Crispy Burger/Regular' => 1, 'Fries/Regular' => 1, $drink => 1]],
            'Combo Meal 1' => [550, [$piece => 2, $drink => 1]],
            'Combo Meal 2' => [800, [$zinger => 1, $piece => 1, 'Chicken Shawarma/Regular' => 1, $drink => 1]],
            'Combo Meal 3' => [450, ['Chicken Shawarma/Regular' => 1, $wing => 4, $drink => 1]],
            'Sandwich Meal' => [700, ['Watan Special Sandwich/Regular' => 1, 'Fries/Regular' => 1, $drink => 1]],
            '2 Person Meal' => [800, [$zinger => 2, $drink => 2]],
            '3 Person Meal' => [1550, [$zinger => 3, $wing => 8, 'Soft Drink/1 Liter' => 1]],
            '5 Person Meal' => [3400, [$zinger => 5, $piece => 5, 'Fries/Family' => 1, 'Soft Drink/1.5 Liter' => 1]],
        ];
        // Samosas are sold in fours, so four is one plate.
        $deals['Samosa Deal'] = [300, ['Small Roll/1 piece' => 6, 'Samosa/4 pieces' => 1]];

        foreach ($deals as $name => [$price, $contents]) {
            $deal = Deal::create(compact('name', 'price'));
            foreach ($contents as $key => $quantity) {
                if (! str_ends_with($key, ' Pizza')) {
                    $deal->items()->create(['product_variant_id' => $this->variants[$key]->id, 'quantity' => $quantity]);

                    continue;
                }
                // Deal prices add up only with the Rs 550 / 850 / 1100 flavours, so dearer ones are left out.
                $size = strtok($key, ' ');
                $options = array_map(fn ($flavour) => $this->variants["$flavour Pizza/$size"]->id, ['Chicken Tikka', 'Hot & Spicy', 'Cheese Lover']);
                $deal->items()->create(['product_variant_id' => $options[0], 'quantity' => $quantity, 'label' => $key])->options()->attach($options);
            }
        }
    }

    private function recipe(ProductVariant|Extra $model, array $recipe): void
    {
        foreach ($recipe as $name => $quantity) {
            $model->recipe()->create(['inventory_item_id' => $this->stock[$name]->id, 'quantity' => $quantity]);
        }
    }
}
