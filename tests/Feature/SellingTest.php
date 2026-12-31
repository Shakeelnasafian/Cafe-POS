<?php

namespace Tests\Feature;

use App\Models\Extra;
use App\Models\InventoryItem;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\StockMovement;
use Tests\TestCase;

class SellingTest extends TestCase
{
    private function stock(InventoryItem $item): float
    {
        return $item->fresh()->stock;
    }

    private function zingerDeal(): array
    {
        $chicken = $this->item('Zinger Chicken', 'kg', 5, 900, 'chicken');
        $bun = $this->item('Burger Bun', 'piece', 20, 30);
        $potato = $this->item('Potatoes', 'kg', 10, 100);
        $oil = $this->item('Oil', 'litre', 8, 500);
        $bottle = $this->item('Regular Drink', 'bottle', 10, 60, 'beverage');

        $burger = $this->variant('Zinger Burger', 450, [$chicken->id => 150, $bun->id => 1, $oil->id => 20]);
        $fries = $this->variant('Regular Fries', 200, [$potato->id => 200, $oil->id => 30]);
        $drink = $this->variant('Regular Drink', 100, [$bottle->id => 1]);
        $deal = $this->deal('Zinger Deal', 650, [$burger->id => 1, $fries->id => 1, $drink->id => 1]);

        return compact('chicken', 'bun', 'potato', 'oil', 'bottle', 'burger', 'fries', 'drink', 'deal');
    }

    public function test_selling_one_zinger_deal_deducts_every_ingredient_exactly(): void
    {
        $s = $this->zingerDeal();
        $this->actAs('cashier');

        $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'deal', 'id' => $s['deal']->id, 'quantity' => 1]], ['amount_received' => 1000]))
            ->assertCreated()->assertJsonPath('data.total', 650)->assertJsonPath('data.change_due', 350)
            ->assertJsonMissingPath('data.cost_total');

        $this->assertSame(9.0, $this->stock($s['bottle']));
        $this->assertSame(4850.0, $this->stock($s['chicken']));
        $this->assertSame(19.0, $this->stock($s['bun']));
        $this->assertSame(9800.0, $this->stock($s['potato']));
        $this->assertSame(7950.0, $this->stock($s['oil']));
        // 135 chicken + 30 bun + 25 oil + 20 potato + 60 drink
        $this->assertSame(270.0, Sale::first()->cost_total);
    }

    public function test_the_same_sale_sent_twice_is_recorded_and_deducted_once(): void
    {
        $s = $this->zingerDeal();
        $this->actAs('cashier');
        $payload = $this->salePayload([['type' => 'deal', 'id' => $s['deal']->id, 'quantity' => 1]]);

        $first = $this->postJson('/api/v1/sales', $payload)->assertCreated()->json('data.invoice_no');
        $this->postJson('/api/v1/sales', $payload)->assertOk()->assertJsonPath('data.invoice_no', $first);

        $this->assertSame(1, Sale::count());
        $this->assertSame(9.0, $this->stock($s['bottle']));
    }

    public function test_shared_ingredients_across_lines_and_extras_are_summed(): void
    {
        $s = $this->zingerDeal();
        $extra = Extra::create(['name' => 'Extra patty', 'price' => 150]);
        $extra->recipe()->create(['inventory_item_id' => $s['chicken']->id, 'quantity' => 150]);
        $s['burger']->product->extras()->attach($extra);
        $this->actAs('cashier');

        $this->postJson('/api/v1/sales', $this->salePayload([
            ['type' => 'product', 'id' => $s['burger']->id, 'quantity' => 2, 'extras' => [['id' => $extra->id, 'quantity' => 1]]],
            ['type' => 'deal', 'id' => $s['deal']->id, 'quantity' => 1],
        ]))->assertCreated()->assertJsonPath('data.total', 1850); // 2 x (450 + 150) + 650

        // 2 burgers + 2 patties + 1 in the deal = 5 x 150 g
        $this->assertSame(4250.0, $this->stock($s['chicken']));
        $this->assertSame(1, StockMovement::where('type', 'sale')->where('inventory_item_id', $s['chicken']->id)->count());
    }

    public function test_discounts(): void
    {
        $v = $this->variant('Roll', 333);
        $this->actAs('cashier');
        $line = [['type' => 'product', 'id' => $v->id, 'quantity' => 1]];

        $this->postJson('/api/v1/sales', $this->salePayload($line, ['discount_type' => 'percent', 'discount_value' => 10]))
            ->assertJsonPath('data.discount_amount', 33)->assertJsonPath('data.total', 300);
        $this->postJson('/api/v1/sales', $this->salePayload($line, ['discount_type' => 'fixed', 'discount_value' => 5000]))
            ->assertJsonPath('data.total', 0);
        $this->postJson('/api/v1/sales', $this->salePayload($line, ['discount_type' => 'percent', 'discount_value' => 150]))
            ->assertUnprocessable();
    }

    public function test_cash_short_of_the_total_is_refused(): void
    {
        $v = $this->variant('Roll', 300);
        $this->actAs('cashier');
        $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $v->id, 'quantity' => 1]], ['amount_received' => 200]))
            ->assertUnprocessable();
        $this->assertSame(0, Sale::count());
    }

    public function test_online_sale_with_an_outdated_price_is_refused(): void
    {
        $v = $this->variant('Roll', 300);
        $this->actAs('cashier');
        $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $v->id, 'quantity' => 1]], ['expected_total' => 250]))
            ->assertConflict()->assertJsonPath('code', 'prices_changed');
    }

    public function test_offline_sale_keeps_the_price_paid_even_if_the_menu_changed(): void
    {
        $bottle = $this->item('Drink', 'bottle', 1, 60);
        $v = $this->variant('Drink', 100, [$bottle->id => 1]);
        $v->update(['price' => 120]);
        $v->product->delete();
        Setting::write(['block_short_stock' => true]);
        $cashier = $this->user('cashier');
        $this->actAs('admin');

        $this->postJson('/api/v1/sales', $this->salePayload(
            [['type' => 'product', 'id' => $v->id, 'quantity' => 3, 'unit_price' => 100]],
            ['offline' => true, 'offline_ref' => 'OFF-A1-1', 'cashier_id' => $cashier->id, 'sold_at' => now()->subHours(3)->toIso8601String()],
        ))->assertCreated()->assertJsonPath('data.total', 300);

        $sale = Sale::first();
        $this->assertSame($cashier->id, $sale->user_id);
        $this->assertNotNull($sale->synced_by);
        $this->assertStringContainsString('120', $sale->review_note);
        $this->assertEqualsWithDelta(now()->subHours(3)->timestamp, $sale->sold_at->timestamp, 2);
        $this->assertSame(-2.0, $this->stock($bottle));
    }

    public function test_short_stock_warns_by_default_and_blocks_when_set(): void
    {
        $bottle = $this->item('Drink', 'bottle', 1, 60);
        $v = $this->variant('Drink', 100, [$bottle->id => 1]);
        $this->actAs('cashier');
        $line = [['type' => 'product', 'id' => $v->id, 'quantity' => 2]];

        Setting::write(['block_short_stock' => true]);
        $this->postJson('/api/v1/sales', $this->salePayload($line))->assertUnprocessable()
            ->assertJsonPath('errors.stock.0', 'Drink: needs 2 bottles, record shows 1 bottles');
        $this->assertSame(1.0, $this->stock($bottle));

        Setting::write(['block_short_stock' => false]);
        $this->postJson('/api/v1/sales', $this->salePayload($line))->assertCreated()->assertJsonCount(1, 'warnings');
        $this->assertSame(-1.0, $this->stock($bottle));
    }

    public function test_cancelling_before_cooking_restores_stock_once(): void
    {
        $s = $this->zingerDeal();
        $this->actAs('admin');
        $id = $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'deal', 'id' => $s['deal']->id, 'quantity' => 1]]))->json('data.id');

        $this->postJson("/api/v1/sales/$id/cancel", ['reason' => 'Changed mind', 'food_made' => false])->assertOk();
        $this->postJson("/api/v1/sales/$id/cancel", ['reason' => 'Again', 'food_made' => false])->assertUnprocessable();

        $this->assertSame(10.0, $this->stock($s['bottle']));
        $this->assertSame(5000.0, $this->stock($s['chicken']));
    }

    public function test_cancelling_after_cooking_records_wastage(): void
    {
        $s = $this->zingerDeal();
        $this->actAs('admin');
        $id = $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $s['burger']->id, 'quantity' => 1]]))->json('data.id');
        $this->postJson("/api/v1/sales/$id/cancel", ['reason' => 'Wrong order', 'food_made' => true])->assertOk();

        $this->assertSame(4850.0, $this->stock($s['chicken']));
        $this->assertSame(-150.0, StockMovement::where('type', 'wastage')->where('inventory_item_id', $s['chicken']->id)->sole()->quantity);
    }

    public function test_editing_the_recipe_later_does_not_change_what_a_cancel_restores(): void
    {
        $s = $this->zingerDeal();
        $this->actAs('admin');
        $id = $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $s['burger']->id, 'quantity' => 1]]))->json('data.id');
        $s['burger']->recipe()->update(['quantity' => 999]);
        $this->postJson("/api/v1/sales/$id/cancel", ['reason' => 'x', 'food_made' => false])->assertOk();
        $this->assertSame(5000.0, $this->stock($s['chicken']));
    }

    public function test_unavailable_products_and_unlinked_extras_are_refused(): void
    {
        $v = $this->variant('Roll', 300);
        $extra = Extra::create(['name' => 'Cheese', 'price' => 50]);
        $this->actAs('cashier');
        $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $v->id, 'quantity' => 1, 'extras' => [['id' => $extra->id, 'quantity' => 1]]]]))->assertUnprocessable();
        $v->product->update(['is_available' => false]);
        $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $v->id, 'quantity' => 1]]))->assertUnprocessable();
    }

    public function test_a_deal_is_off_while_one_of_its_products_is_off(): void
    {
        $s = $this->zingerDeal();
        $s['fries']->product->update(['is_available' => false]);
        $this->actAs('cashier');
        $this->getJson('/api/v1/catalog')->assertJsonCount(0, 'deals');
        $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'deal', 'id' => $s['deal']->id, 'quantity' => 1]]))->assertUnprocessable();
    }

    public function test_only_admin_and_cashier_can_sell(): void
    {
        $v = $this->variant('Roll', 300);
        foreach (['admin' => 201, 'cashier' => 201, 'manager' => 403, 'inventory_manager' => 403] as $role => $status) {
            $this->actAs($role);
            $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $v->id, 'quantity' => 1]]))->assertStatus($status);
        }
    }
}
