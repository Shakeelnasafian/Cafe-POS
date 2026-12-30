<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Units;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Every report returns the same shape (title, columns, rows, totals), so the screen, PDF and Excel
 * versions are always the same numbers. Column types: text, date, number, money.
 */
class ReportService
{
    /** report => ability needed */
    public const REPORTS = [
        'sales-daily' => 'reports.finance',
        'sales-monthly' => 'reports.finance',
        'products' => 'reports.finance',
        'deals' => 'reports.finance',
        'payments' => 'reports.finance',
        'cashiers' => 'reports.finance',
        'expenses' => 'reports.finance',
        'profit-loss' => 'reports.finance',
        'inventory' => 'reports.stock',
        'chicken' => 'reports.stock',
        'purchases' => 'reports.stock',
        'wastage' => 'reports.stock',
    ];

    public function run(string $report, string $from, string $to): array
    {
        return $this->{Str::camel($report)}($from, $to);
    }

    private function sales(string $from, string $to): Builder
    {
        return Sale::where('status', 'completed')->whereBetween('business_date', [$from, $to]);
    }

    private function salesDaily(string $from, string $to): array
    {
        return $this->salesBy('Daily sales', 'Date', 'business_date', $from, $to);
    }

    private function salesMonthly(string $from, string $to): array
    {
        return $this->salesBy('Monthly sales', 'Month', 'substr(business_date, 1, 7)', $from, $to);
    }

    private function salesBy(string $title, string $label, string $period, string $from, string $to): array
    {
        $rows = $this->sales($from, $to)->toBase()->selectRaw("$period as period, count(*) as orders, sum(subtotal) as gross, sum(discount_amount) as discount, sum(delivery_charge) as delivery, sum(total) as net, sum(cost_total) as cost")
            ->groupByRaw($period)->orderBy('period')->get()
            ->map(fn ($r) => [
                'period' => (string) $r->period, 'orders' => (int) $r->orders, 'gross' => (float) $r->gross, 'discount' => (float) $r->discount, 'delivery' => (float) $r->delivery,
                'net' => (float) $r->net, 'cost' => (float) $r->cost, 'profit' => round($r->net - $r->cost, 2),
            ])->all();

        return $this->table($title, ['period' => $label, 'orders' => '#Orders', 'gross' => '$Before discount', 'discount' => '$Discounts', 'delivery' => '$Delivery charges', 'net' => '$Sales', 'cost' => '$Ingredient cost', 'profit' => '$Gross profit'], $rows);
    }

    private function products(string $from, string $to): array
    {
        $rows = [];
        $blank = ['quantity' => 0, 'in_deals' => 0, 'revenue' => 0.0, 'cost' => 0.0, 'profit' => 0.0];
        SaleItem::whereIn('sale_id', $this->sales($from, $to)->select('id'))->lazyById(1000)->each(function ($item) use (&$rows, $blank) {
            if ($item->deal_id) {
                foreach ($item->contents ?? [] as $part) {
                    $rows[$part['variant_id']] ??= ['name' => $part['name']] + $blank;
                    $rows[$part['variant_id']]['in_deals'] += $part['quantity'] * $item->quantity;
                }

                return;
            }
            $row = &$rows[$item->product_variant_id];
            $row ??= ['name' => $item->name] + $blank;
            $row['quantity'] += $item->quantity;
            $row['revenue'] += $item->line_total;
            $row['cost'] += $item->unit_cost * $item->quantity;
        });

        return $this->table('Product sales', ['name' => 'Product', 'quantity' => '#Sold alone', 'in_deals' => '#Sold in deals', 'revenue' => '$Sales (alone)', 'cost' => '$Cost (alone)', 'profit' => '$Profit (alone)'], $this->withProfit($rows),
            'Bill discounts are not split between products. Money from deals is in the deal report.');
    }

    private function deals(string $from, string $to): array
    {
        $rows = SaleItem::whereNotNull('deal_id')->whereIn('sale_id', $this->sales($from, $to)->select('id'))->toBase()
            ->selectRaw('deal_id, max(name) as name, sum(quantity) as quantity, sum(line_total) as revenue, sum(unit_cost * quantity) as cost')->groupBy('deal_id')->get()
            ->map(fn ($r) => ['name' => $r->name, 'quantity' => (int) $r->quantity, 'revenue' => (float) $r->revenue, 'cost' => (float) $r->cost])->all();

        return $this->table('Deal sales', ['name' => 'Deal', 'quantity' => '#Sold', 'revenue' => '$Sales', 'cost' => '$Cost', 'profit' => '$Profit'], $this->withProfit($rows), 'Before bill discounts.');
    }

    private function withProfit(array $rows): array
    {
        $rows = array_map(fn ($r) => ['revenue' => round($r['revenue'], 2), 'cost' => round($r['cost'], 2), 'profit' => round($r['revenue'] - $r['cost'], 2)] + $r, array_values($rows));
        usort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return $rows;
    }

    private function payments(string $from, string $to): array
    {
        $rows = $this->sales($from, $to)->toBase()->selectRaw('payment_method, count(*) as orders, sum(total) as net')->groupBy('payment_method')->orderByDesc('net')->get()
            ->map(fn ($r) => ['method' => ucfirst($r->payment_method), 'orders' => (int) $r->orders, 'net' => (float) $r->net])->all();

        return $this->table('Sales by payment method', ['method' => 'Method', 'orders' => '#Orders', 'net' => '$Sales'], $rows);
    }

    private function cashiers(string $from, string $to): array
    {
        $rows = $this->sales($from, $to)->toBase()->join('users', 'users.id', '=', 'sales.user_id')
            ->selectRaw("users.name, count(*) as orders, sum(discount_amount) as discount, sum(total) as net, sum(case when payment_method = 'cash' then total else 0 end) as cash")
            ->groupBy('users.id', 'users.name')->orderByDesc('net')->get()
            ->map(fn ($r) => ['name' => $r->name, 'orders' => (int) $r->orders, 'discount' => (float) $r->discount, 'cash' => (float) $r->cash, 'net' => (float) $r->net])->all();

        return $this->table('Sales by cashier', ['name' => 'Cashier', 'orders' => '#Orders', 'discount' => '$Discounts given', 'cash' => '$Cash taken', 'net' => '$Sales'], $rows);
    }

    private function inventory(string $from, string $to): array
    {
        return $this->stockReport('Inventory', $from, $to);
    }

    private function chicken(string $from, string $to): array
    {
        return $this->stockReport('Chicken stock', $from, $to, 'chicken');
    }

    /** Opening + bought + other - used - wasted = closing, in each item's own unit. */
    private function stockReport(string $title, string $from, string $to, ?string $category = null): array
    {
        $sums = StockMovement::where('business_date', '<=', $to)->toBase()->selectRaw('inventory_item_id,
            sum(case when business_date < ? then quantity else 0 end) as opening,
            sum(case when business_date >= ? and type = ? then quantity else 0 end) as bought,
            sum(case when business_date >= ? and type in (?, ?) then quantity else 0 end) as used,
            sum(case when business_date >= ? and type = ? then quantity else 0 end) as wasted,
            sum(quantity) as closing', [$from, $from, 'purchase', $from, 'sale', 'sale_cancelled', $from, 'wastage'])
            ->groupBy('inventory_item_id')->get()->keyBy('inventory_item_id');

        $rows = InventoryItem::withTrashed()->when($category, fn ($q) => $q->where('category', $category))->orderBy('name')->get()
            ->reject(fn ($i) => $i->trashed() && ! $sums->has($i->id))
            ->map(function ($item) use ($sums) {
                $s = $sums->get($item->id);
                $unit = fn ($v) => round(Units::fromBase((float) $v, $item->unit), 3);
                $opening = (float) ($s->opening ?? 0);
                $closing = (float) ($s->closing ?? 0);
                $known = $opening + (float) ($s->bought ?? 0) + (float) ($s->used ?? 0) + (float) ($s->wasted ?? 0);

                return [
                    'name' => $item->name, 'unit' => ['kg' => 'KG', 'litre' => 'Litre'][$item->unit] ?? $item->unit,
                    'opening' => $unit($opening), 'bought' => $unit($s->bought ?? 0), 'used' => $unit(-($s->used ?? 0)) + 0, 'wasted' => $unit(-($s->wasted ?? 0)) + 0,
                    'other' => $unit($closing - $known), 'closing' => $unit($closing), 'value' => round(max($closing, 0) * $item->average_cost, 2),
                ];
            })->values()->all();

        return $this->table($title, ['name' => 'Item', 'unit' => 'Unit', 'opening' => '~Opening', 'bought' => '~Bought', 'used' => '~Used in sales', 'wasted' => '~Wasted', 'other' => '~Other changes', 'closing' => '~Closing', 'value' => '$Value'], $rows,
            'Other changes are opening entries, manual stock in or out, and stock counts. Value uses today\'s average cost.');
    }

    private function purchases(string $from, string $to): array
    {
        $rows = Purchase::with('supplier:id,name')->withSum('payments as paid', 'amount')->where('status', 'received')->whereBetween('purchase_date', [$from, $to])->orderBy('purchase_date')->orderBy('id')->get()
            ->map(fn ($p) => ['date' => $p->purchase_date, 'number' => "#{$p->id}", 'supplier' => $p->supplier->name, 'invoice' => $p->supplier_invoice ?? '', 'total' => $p->total, 'paid' => (float) $p->paid])->all();

        return $this->table('Purchases', ['date' => 'Date', 'number' => 'Purchase', 'supplier' => 'Supplier', 'invoice' => 'Supplier bill', 'total' => '$Total', 'paid' => '$Paid against it'], $rows);
    }

    private function wastage(string $from, string $to): array
    {
        $rows = StockMovement::with('item')->where('type', 'wastage')->whereBetween('business_date', [$from, $to])->orderBy('id')->get()
            ->map(fn ($m) => ['date' => $m->business_date, 'name' => $m->item->name, 'quantity' => Units::format(-$m->quantity, $m->item->unit), 'reason' => $m->note ?? '', 'value' => round(-$m->quantity * $m->unit_cost, 2)])->all();

        return $this->table('Wastage', ['date' => 'Date', 'name' => 'Item', 'quantity' => 'Quantity', 'reason' => 'Reason', 'value' => '$Cost'], $rows);
    }

    private function expenses(string $from, string $to): array
    {
        $rows = Expense::with('category')->whereBetween('spent_on', [$from, $to])->orderBy('spent_on')->orderBy('id')->get()
            ->map(fn ($e) => ['date' => $e->spent_on, 'category' => $e->category->name, 'description' => $e->description ?? '', 'method' => ucfirst($e->method), 'amount' => $e->amount])->all();

        return $this->table('Expenses', ['date' => 'Date', 'category' => 'Category', 'description' => 'Description', 'method' => 'Paid by', 'amount' => '$Amount'], $rows);
    }

    private function profitLoss(string $from, string $to): array
    {
        $p = $this->profit($from, $to);
        $rows = [
            ['line' => 'Sales before discounts', 'amount' => $p['gross']],
            ['line' => 'Discounts', 'amount' => -$p['discount']],
            ['line' => 'Delivery charges', 'amount' => $p['delivery']],
            ['line' => 'Sales', 'amount' => $p['sales'], 'strong' => true],
            ['line' => 'Ingredient cost of sales', 'amount' => -$p['cost']],
            ['line' => 'Gross profit', 'amount' => round($p['sales'] - $p['cost'], 2), 'strong' => true],
            ['line' => 'Wastage', 'amount' => -$p['wastage']],
            ['line' => 'Stock removed or lost at count', 'amount' => -$p['stock_loss']],
        ];
        $byCategory = Expense::whereBetween('spent_on', [$from, $to])->join('expense_categories', 'expense_categories.id', '=', 'expense_category_id')->toBase()
            ->selectRaw('expense_categories.name, sum(amount) as amount')->groupBy('expense_categories.id', 'expense_categories.name')->orderBy('expense_categories.name')->get();
        foreach ($byCategory as $e) {
            $rows[] = ['line' => $e->name, 'amount' => -(float) $e->amount];
        }
        $rows[] = ['line' => 'Net profit', 'amount' => $p['profit'], 'strong' => true];
        $rows = array_map(fn ($r) => ['amount' => $r['amount'] + 0.0] + $r, $rows);

        return ['totals' => null] + $this->table('Profit and loss', ['line' => 'Item', 'amount' => '$Amount'], $rows, 'Buying stock is not a cost here until the stock is used, wasted or lost.');
    }

    /** @return array{gross: float, discount: float, delivery: float, sales: float, orders: int, cost: float, wastage: float, stock_loss: float, expenses: float, profit: float} */
    public function profit(string $from, string $to): array
    {
        $s = $this->sales($from, $to)->toBase()->selectRaw('count(*) as orders, sum(subtotal) as gross, sum(discount_amount) as discount, sum(delivery_charge) as delivery, sum(total) as net, sum(cost_total) as cost')->first();
        $lost = fn (array $types) => round(-(float) StockMovement::whereIn('type', $types)->whereBetween('business_date', [$from, $to])->toBase()->selectRaw('sum(quantity * unit_cost) as v')->value('v'), 2) + 0.0;
        $wastage = $lost(['wastage']);
        $stockLoss = $lost(['stock_out', 'count']);
        $expenses = (float) Expense::whereBetween('spent_on', [$from, $to])->sum('amount');

        return [
            'gross' => (float) $s->gross, 'discount' => (float) $s->discount, 'delivery' => (float) $s->delivery, 'sales' => (float) $s->net, 'orders' => (int) $s->orders, 'cost' => (float) $s->cost,
            'wastage' => $wastage, 'stock_loss' => $stockLoss, 'expenses' => $expenses,
            'profit' => round($s->net - $s->cost - $wastage - $stockLoss - $expenses, 2),
        ];
    }

    public function dashboard(User $user): array
    {
        $today = Setting::businessDate();
        $month = Carbon::parse($today)->startOfMonth()->toDateString();
        $items = InventoryItem::orderBy('name')->get();
        $low = InventoryItem::low()->orderBy('name')->get();
        $data = [
            'date' => $today,
            'inventory' => [
                'items' => $items->count(),
                'value' => round($items->sum(fn ($i) => max($i->stock, 0) * $i->average_cost), 2),
                'low' => $low->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'stock' => Units::format($i->stock, $i->unit), 'level' => Units::format($i->low_stock_level, $i->unit)]),
                'chicken' => $items->where('category', 'chicken')->values()->map(fn ($i) => [
                    'id' => $i->id, 'name' => $i->name, 'stock' => Units::format($i->stock, $i->unit),
                    'is_low' => $i->stock < 0 || ($i->low_stock_level > 0 && $i->stock <= $i->low_stock_level),
                ]),
            ],
        ];
        if (! $user->allows('finance.view')) {
            return $data;
        }

        $start = Carbon::parse($today)->subDays(13);
        $byDay = $this->sales($start->toDateString(), $today)->toBase()->selectRaw('business_date, sum(total) as net')->groupBy('business_date')->pluck('net', 'business_date');

        return $data + [
            'today' => $this->profit($today, $today),
            'month' => $this->profit($month, $today),
            'trend' => collect(range(0, 13))->map(fn ($i) => $start->copy()->addDays($i)->toDateString())->map(fn ($d) => ['date' => $d, 'sales' => (float) ($byDay[$d] ?? 0)]),
            'top' => SaleItem::whereIn('sale_id', $this->sales($month, $today)->select('id'))->toBase()->selectRaw('name, sum(quantity) as quantity, sum(line_total) as sales')
                ->groupBy('name')->orderByDesc('sales')->limit(6)->get()->map(fn ($r) => ['name' => $r->name, 'quantity' => (int) $r->quantity, 'sales' => (float) $r->sales]),
            'recent' => Sale::with('cashier:id,name')->orderByDesc('sold_at')->orderByDesc('id')->limit(8)->get()->map(fn ($s) => [
                ...$s->only('id', 'invoice_no', 'total', 'status', 'payment_method', 'sold_at'), 'cashier' => $s->cashier->name,
            ]),
            'to_review' => Sale::whereNotNull('review_note')->where('business_date', '>=', $month)->count(),
        ];
    }

    /**
     * @param  array<string, string>  $columns  key => label; "$" money, "#" whole number, "~" decimal
     */
    private function table(string $title, array $columns, array $rows, ?string $note = null): array
    {
        $types = ['$' => 'money', '#' => 'number', '~' => 'decimal'];
        $defs = [];
        $totals = [];
        foreach ($columns as $key => $label) {
            $type = $types[$label[0]] ?? 'text';
            $defs[] = ['key' => $key, 'label' => $type === 'text' ? $label : substr($label, 1), 'type' => $type];
            // Quantities in different units are never added together.
            if (in_array($type, ['money', 'number'], true)) {
                $totals[$key] = round(array_sum(array_column($rows, $key)), 2);
            }
        }

        return ['title' => $title, 'columns' => $defs, 'rows' => $rows, 'totals' => $rows && $totals ? [array_key_first($columns) => 'Total'] + $totals : null, 'note' => $note];
    }
}
