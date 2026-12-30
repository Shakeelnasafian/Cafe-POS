<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Sale;
use App\Services\ReportService;
use App\Services\SaleService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private function sell($user, array $items, string $at, array $extra = []): Sale
    {
        Carbon::setTestNow($at);

        return app(SaleService::class)->create($this->salePayload($items, $extra), $user);
    }

    public function test_figures_agree_across_reports(): void
    {
        Carbon::setTestNow('2026-03-01 12:00');
        $user = $this->actAs('admin');
        $bottle = $this->item('Drink', 'bottle', 100, 60);
        $drink = $this->variant('Drink', 100, [$bottle->id => 1]);
        $deal = $this->deal('Twin', 180, [$drink->id => 2]);

        $this->sell($user, [['type' => 'product', 'id' => $drink->id, 'quantity' => 3]], '2026-03-10 20:00', ['discount_type' => 'fixed', 'discount_value' => 20]);
        // 1 am belongs to the evening of the 10th.
        $this->sell($user, [['type' => 'deal', 'id' => $deal->id, 'quantity' => 2]], '2026-03-11 01:00', ['payment_method' => 'card']);
        $spoiled = $this->sell($user, [['type' => 'product', 'id' => $drink->id, 'quantity' => 1]], '2026-03-11 20:00');
        app(SaleService::class)->cancel($spoiled, $user, 'Dropped', true);
        $rent = ExpenseCategory::create(['name' => 'Shop rent']);
        Expense::create(['expense_category_id' => $rent->id, 'amount' => 50, 'spent_on' => '2026-03-11', 'method' => 'cash', 'user_id' => $user->id]);

        $run = fn ($name) => $this->getJson("/api/v1/reports/$name?from=2026-03-10&to=2026-03-11")->assertOk()->json();

        $daily = $run('sales-daily');
        $this->assertCount(1, $daily['rows']);
        $this->assertEquals(['period' => '2026-03-10', 'orders' => 2, 'gross' => 660, 'discount' => 20, 'delivery' => 0, 'net' => 640, 'cost' => 420, 'profit' => 220], $daily['rows'][0]);
        $this->assertEquals('2026-03', $run('sales-monthly')['rows'][0]['period']);

        $product = $run('products')['rows'][0];
        $this->assertEquals([3, 4, 300], [$product['quantity'], $product['in_deals'], $product['revenue']]);
        $this->assertEquals(360, $run('deals')['totals']['revenue']);
        $this->assertEquals(640, $run('payments')['totals']['net']);
        $this->assertEquals(60, $run('wastage')['totals']['value']);

        $stock = $run('inventory')['rows'][0];
        $this->assertEquals([100, 7, 1, 0, 92], [$stock['opening'], $stock['used'], $stock['wasted'], $stock['other'], $stock['closing']]);

        // 640 sales - 420 ingredients - 60 wastage - 50 rent
        $this->assertSame(110.0, app(ReportService::class)->profit('2026-03-10', '2026-03-11')['profit']);
        $lines = array_column($run('profit-loss')['rows'], 'amount', 'line');
        $this->assertEquals([110, -50], [$lines['Net profit'], $lines['Shop rent']]);
    }

    public function test_every_report_exports_as_pdf_and_excel(): void
    {
        $user = $this->actAs('admin');
        $item = $this->item('Zinger', 'kg', 5, 900, 'chicken');
        $variant = $this->variant('=Burger', 450, [$item->id => 150]);
        app(SaleService::class)->create($this->salePayload([['type' => 'product', 'id' => $variant->id, 'quantity' => 1]]), $user);
        $day = now()->subDay()->toDateString().'&to='.now()->toDateString();
        foreach (array_keys(ReportService::REPORTS) as $name) {
            $this->get("/api/v1/reports/$name/export?format=xlsx&from=$day")->assertOk()->assertDownload();
        }
        foreach (['products', 'inventory', 'profit-loss'] as $name) {
            $pdf = $this->get("/api/v1/reports/$name/export?format=pdf&from=$day")->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('today.sales', 450);
        $sale = Sale::first();
        foreach (['58mm', '80mm', 'a6', 'a4'] as $paper) {
            $this->assertStringStartsWith('%PDF', $this->get("/api/v1/sales/{$sale->id}/pdf?paper=$paper")->assertOk()->getContent());
        }
        $this->get("/api/v1/reports/nonsense/export?format=pdf&from=$day")->assertNotFound();
    }
}
