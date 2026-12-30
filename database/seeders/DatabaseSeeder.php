<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use Illuminate\Database\Seeder;

/** What every new shop needs. Safe to run more than once. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Boneless Chicken', 'Zinger Chicken', 'Broast Chicken', 'Hot Wings'] as $name) {
            InventoryItem::withTrashed()->firstOrCreate(['name' => $name], ['category' => 'chicken', 'unit' => 'kg', 'low_stock_level' => 5000]);
        }
        foreach (['Rent', 'Electricity', 'Gas', 'Salaries', 'Daily expenses', 'Repairs'] as $name) {
            ExpenseCategory::firstOrCreate(['name' => $name]);
        }
    }
}
