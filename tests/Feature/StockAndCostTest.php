<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Supplier;
use App\Support\Units;
use Tests\TestCase;

class StockAndCostTest extends TestCase
{
    public function test_units(): void
    {
        $this->assertSame(1500.0, Units::toBase(1.5, 'kg'));
        $this->assertSame(0.15, Units::fromBase(150, 'kg'));
        $this->assertSame(['kg', 'g'], Units::compatible('kg'));
        $this->assertSame('4.85 KG', Units::format(4850, 'kg'));
        $this->assertSame('9 bottles', Units::format(9, 'bottle'));
    }

    public function test_receiving_a_purchase_adds_stock_once_and_averages_the_price(): void
    {
        $chicken = $this->item('Boneless', 'kg', 10, 800, 'chicken');
        $supplier = Supplier::create(['name' => 'Farm']);
        $this->actAs('inventory_manager');

        $id = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
            'items' => [['inventory_item_id' => $chicken->id, 'quantity' => 30, 'unit' => 'kg', 'unit_price' => 1000]],
        ])->assertCreated()->assertJsonPath('data.status', 'ordered')->json('data.id');
        $this->assertSame(10000.0, $chicken->fresh()->stock);

        $this->postJson("/api/v1/purchases/$id/receive")->assertOk();
        $this->postJson("/api/v1/purchases/$id/receive")->assertUnprocessable();
        $this->postJson("/api/v1/purchases/$id/cancel")->assertUnprocessable();

        $this->assertSame(40000.0, $chicken->fresh()->stock);
        $this->getJson("/api/v1/inventory/{$chicken->id}")->assertJsonPath('data.average_cost', 950)->assertJsonPath('purchases.0.unit_price', 1000);

        $this->postJson("/api/v1/suppliers/{$supplier->id}/payments", ['amount' => 12000, 'method' => 'cash', 'paid_on' => now()->toDateString()])->assertCreated();
        $this->getJson('/api/v1/suppliers')->assertJsonPath('data.0.balance', 18000);
    }

    public function test_purchase_in_grams_of_a_kg_item_and_wrong_unit(): void
    {
        $item = $this->item('Cheese', 'kg', 0);
        $supplier = Supplier::create(['name' => 'Dairy']);
        $this->actAs('admin');
        $body = fn ($unit) => ['supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'receive' => true,
            'items' => [['inventory_item_id' => $item->id, 'quantity' => 500, 'unit' => $unit, 'unit_price' => 2]]];
        $this->postJson('/api/v1/purchases', $body('litre'))->assertUnprocessable();
        $this->postJson('/api/v1/purchases', $body('g'))->assertCreated();
        $this->assertSame(500.0, $item->fresh()->stock);
        $this->assertSame(2.0, $item->fresh()->average_cost);
    }

    public function test_recipe_and_deal_cost_and_profit(): void
    {
        $chicken = $this->item('Zinger', 'kg', 5, 900);
        $bottle = $this->item('Drink', 'bottle', 10, 60);
        $burger = $this->variant('Burger', 450);
        $drink = $this->variant('Drink', 100, [$bottle->id => 1]);
        $this->actAs('manager');

        $this->putJson("/api/v1/recipes/variant/{$burger->id}", ['items' => [['inventory_item_id' => $chicken->id, 'quantity' => 150]]])
            ->assertOk()->assertJsonPath('data.cost', 135)->assertJsonPath('data.profit', 315);
        $this->postJson('/api/v1/deals', ['name' => 'Combo', 'price' => 500, 'items' => [
            ['product_variant_id' => $burger->id, 'quantity' => 1], ['product_variant_id' => $drink->id, 'quantity' => 2],
        ]])->assertCreated()->assertJsonPath('data.cost', 255)->assertJsonPath('data.profit', 245)->assertJsonPath('data.separate_price', 650);

        // A product inside a deal cannot be deleted from under it.
        $this->deleteJson("/api/v1/products/{$burger->product_id}")->assertUnprocessable();
        $this->deleteJson("/api/v1/inventory/{$chicken->id}")->assertUnprocessable();
    }

    public function test_manual_stock_changes_are_recorded(): void
    {
        $item = $this->item('Flour', 'kg', 10, 100);
        $this->actAs('inventory_manager');
        $adjust = fn ($type, $qty, $unit = 'kg') => $this->postJson("/api/v1/inventory/{$item->id}/adjust", ['type' => $type, 'quantity' => $qty, 'unit' => $unit, 'note' => 'test']);

        $adjust('wastage', 500, 'g')->assertOk()->assertJsonPath('data.stock', 9.5);
        $adjust('stock_in', 2)->assertOk()->assertJsonPath('data.stock', 11.5);
        $adjust('count', 11)->assertOk()->assertJsonPath('data.stock', 11);
        $adjust('stock_out', 50)->assertUnprocessable();
        $this->getJson("/api/v1/stock-movements?item_id={$item->id}")->assertJsonPath('total', 4)->assertJsonPath('data.0.change', '-0.5 KG');
        $this->assertSame($item->fresh()->stock, (float) $item->movements()->sum('quantity'));
    }

    public function test_a_form_sent_twice_with_the_same_key_is_saved_once(): void
    {
        $item = $this->item('Flour', 'kg', 0);
        $supplier = Supplier::create(['name' => 'Mill']);
        $this->actAs('admin');
        $body = ['supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'receive' => true,
            'items' => [['inventory_item_id' => $item->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 100]]];
        $first = $this->postJson('/api/v1/purchases', $body, ['Idempotency-Key' => 'abc'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/purchases', $body, ['Idempotency-Key' => 'abc'])->assertCreated()->assertJsonPath('data.id', $first);
        $this->assertSame(5000.0, $item->fresh()->stock);
        $this->postJson('/api/v1/purchases', $body, ['Idempotency-Key' => 'def'])->assertCreated();
        $this->assertSame(10000.0, $item->fresh()->stock);
    }

    public function test_low_stock(): void
    {
        $item = $this->item('Buns', 'piece', 10);
        $this->item('Salt', 'g', 0);
        $item->update(['low_stock_level' => 10]);
        $this->assertSame(['Buns'], InventoryItem::low()->pluck('name')->all());
    }
}
