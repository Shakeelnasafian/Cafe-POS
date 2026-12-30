<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\InventoryItem;
use App\Models\PurchaseItem;
use App\Models\RecipeItem;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\Units;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Requests and responses use the item's own unit (KG, Litre...); storage uses base units. */
class InventoryController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request)
    {
        $filter = $request->validate(['category' => ['nullable', Rule::in(InventoryItem::CATEGORIES)], 'low' => 'nullable|boolean']);

        return ['data' => InventoryItem::query()
            ->when($filter['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filter['low'] ?? false, fn ($q) => $q->low())
            ->orderBy('name')->get()->map(fn ($i) => self::present($i))];
    }

    public function store(Request $request)
    {
        $data = $this->input($request) + $request->validate([
            'opening_stock' => 'nullable|numeric|min:0|max:9999999',
            'opening_cost' => 'nullable|numeric|min:0|max:9999999',
        ]);
        $item = DB::transaction(function () use ($data) {
            $item = InventoryItem::create([
                'name' => $data['name'], 'category' => $data['category'], 'unit' => $data['unit'],
                'low_stock_level' => Units::toBase($data['low_stock_level'] ?? 0, $data['unit']),
                'average_cost' => ($data['opening_cost'] ?? 0) / Units::factor($data['unit']),
            ]);
            if (($data['opening_stock'] ?? 0) > 0) {
                $this->stock->opening($item, Units::toBase($data['opening_stock'], $item->unit), $item->average_cost);
            }
            ActivityLog::record('inventory.created', "Added stock item {$item->name}", $item);

            return $item->refresh();
        });

        return response()->json(['data' => self::present($item)], 201);
    }

    public function show(InventoryItem $item)
    {
        return ['data' => self::present($item), 'purchases' => PurchaseItem::with('purchase.supplier:id,name')
            ->where('inventory_item_id', $item->id)->whereHas('purchase', fn ($q) => $q->where('status', 'received'))
            ->latest('id')->limit(50)->get()->map(fn ($p) => [
                'purchase_id' => $p->purchase_id, 'date' => $p->purchase->purchase_date, 'supplier' => $p->purchase->supplier->name,
                'quantity' => Units::fromBase($p->quantity, $item->unit), 'total' => $p->line_total,
                'unit_price' => round($p->line_total / Units::fromBase($p->quantity, $item->unit), 2),
            ])];
    }

    public function update(Request $request, InventoryItem $item)
    {
        $data = $this->input($request, $item);
        $cost = $request->validate(['average_cost' => 'nullable|numeric|min:0|max:9999999'])['average_cost'] ?? null;
        // Compared with the rounded price on screen, so saving other changes leaves the exact cost alone.
        if ($cost !== null && abs($cost - self::present($item)['average_cost']) >= 0.005) {
            ActivityLog::record('inventory.cost', "Changed the price of {$item->name} from Rs ".self::present($item)['average_cost']." to Rs $cost", $item);
            $item->fill(['average_cost' => $cost / Units::factor($item->unit), 'cost_is_estimate' => false]);
        }
        $item->update([
            'name' => $data['name'], 'category' => $data['category'], 'unit' => $data['unit'],
            'low_stock_level' => Units::toBase($data['low_stock_level'] ?? 0, $data['unit']),
        ]);
        ActivityLog::record('inventory.updated', "Updated stock item {$item->name}", $item);

        return ['data' => self::present($item)];
    }

    public function destroy(InventoryItem $item)
    {
        if (RecipeItem::where('inventory_item_id', $item->id)->exists()) {
            throw ValidationException::withMessages(['item' => "{$item->name} is used in recipes. Remove it from them first."]);
        }
        $item->delete();
        ActivityLog::record('inventory.deleted', "Deleted stock item {$item->name}", $item);

        return response()->noContent();
    }

    public function adjust(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(StockMovement::MANUAL)],
            'quantity' => ['required', 'numeric', $request->input('type') === 'count' ? 'min:0' : 'gt:0', 'max:9999999'],
            'unit' => ['required', Rule::in(Units::compatible($item->unit))],
            'unit_cost' => 'nullable|numeric|min:0|max:9999999',
            'note' => 'required_unless:type,count|nullable|string|max:255',
        ], ['note.required_unless' => 'Write a reason so this can be checked later.']);

        $cost = $data['type'] === 'stock_in' && isset($data['unit_cost']) ? $data['unit_cost'] / Units::factor($data['unit']) : null;
        $move = $this->stock->adjust($item, $data['type'], Units::toBase($data['quantity'], $data['unit']), $data['note'] ?? null, $cost);
        ActivityLog::record("stock.{$data['type']}", "{$item->name}: ".Units::format($move->quantity, $item->unit).($move->note ? " ({$move->note})" : ''), $item);

        return ['data' => self::present($item->refresh())];
    }

    public function movements(Request $request)
    {
        $filter = $request->validate([
            'item_id' => 'nullable|integer', 'type' => 'nullable|string|max:20', 'from' => 'nullable|date', 'to' => 'nullable|date',
            'category' => ['nullable', Rule::in(InventoryItem::CATEGORIES)],
        ]);

        return StockMovement::with('item', 'user:id,name')
            ->when($filter['item_id'] ?? null, fn ($q, $v) => $q->where('inventory_item_id', $v))
            ->when($filter['category'] ?? null, fn ($q, $v) => $q->whereHas('item', fn ($q) => $q->where('category', $v)))
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('business_date', '>=', $v))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('business_date', '<=', $v))
            ->orderByDesc('id')->paginate(50)->through(fn ($m) => [
                ...$m->only('id', 'type', 'note', 'occurred_at'),
                'item' => $m->item->name,
                'user' => $m->user?->name,
                'change' => ($m->quantity > 0 ? '+' : '').Units::format($m->quantity, $m->item->unit),
                'balance' => Units::format($m->balance_after, $m->item->unit),
                'value' => round($m->quantity * $m->unit_cost, 2),
            ]);
    }

    private function input(Request $request, ?InventoryItem $item = null): array
    {
        // Changing KG to pieces would make past quantities meaningless.
        $units = $item ? Units::compatible($item->unit) : array_keys(Units::ALL);

        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('inventory_items')->ignore($item)->whereNull('deleted_at')],
            'category' => ['required', Rule::in(InventoryItem::CATEGORIES)],
            'unit' => ['required', Rule::in($units)],
            'low_stock_level' => 'nullable|numeric|min:0|max:9999999',
        ]);
    }

    public static function present(InventoryItem $item): array
    {
        return [
            ...$item->only('id', 'name', 'category', 'unit'),
            'base_unit' => Units::ALL[$item->unit][0],
            'units' => Units::compatible($item->unit),
            'stock' => Units::fromBase($item->stock, $item->unit),
            'stock_label' => Units::format($item->stock, $item->unit),
            'low_stock_level' => Units::fromBase($item->low_stock_level, $item->unit),
            'low_label' => Units::format($item->low_stock_level, $item->unit),
            'average_cost' => round($item->average_cost * Units::factor($item->unit), 2),
            'cost_per_base' => $item->average_cost,
            'cost_is_estimate' => (bool) $item->cost_is_estimate,
            'value' => round(max($item->stock, 0) * $item->average_cost, 2),
            'is_low' => $item->stock < 0 || ($item->low_stock_level > 0 && $item->stock <= $item->low_stock_level),
        ];
    }
}
