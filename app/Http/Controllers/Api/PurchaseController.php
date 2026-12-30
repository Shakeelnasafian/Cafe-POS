<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Models\InventoryItem;
use App\Models\Purchase;
use App\Services\PurchaseService;
use App\Support\Units;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request)
    {
        $filter = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date', 'supplier_id' => 'nullable|integer',
            'status' => 'nullable|in:ordered,received,cancelled',
        ]);

        return Purchase::with('supplier:id,name')->withCount('items')
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('purchase_date', '>=', $v))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('purchase_date', '<=', $v))
            ->when($filter['supplier_id'] ?? null, fn ($q, $v) => $q->where('supplier_id', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('purchase_date')->orderByDesc('id')->paginate(30);
    }

    public function show(Purchase $purchase)
    {
        $purchase->load('supplier:id,name', 'items.item', 'payments');

        return ['data' => [
            ...$purchase->only('id', 'supplier_invoice', 'purchase_date', 'status', 'total', 'note', 'received_at', 'supplier', 'payments'),
            'items' => $purchase->items->map(fn ($i) => [
                'name' => $i->item->name, 'quantity' => Units::format($i->quantity, $i->item->unit), 'line_total' => $i->line_total,
                'unit_price' => round($i->line_total / Units::fromBase($i->quantity, $i->item->unit), 2), 'unit' => $i->item->unit,
            ]),
        ]];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'supplier_invoice' => 'nullable|string|max:100',
            'purchase_date' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
            'receive' => 'boolean',
            'paid_amount' => 'nullable|numeric|min:0|max:999999999',
            'payment_method' => ['nullable', Rule::in(StoreSaleRequest::PAYMENT_METHODS)],
            'items' => 'required|array|min:1|max:100',
            'items.*.inventory_item_id' => ['required', Rule::exists('inventory_items', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => 'required|numeric|gt:0|max:9999999',
            'items.*.unit' => ['required', Rule::in(array_keys(Units::ALL))],
            'items.*.unit_price' => 'required|numeric|min:0|max:99999999',
        ]);
        $units = InventoryItem::whereIn('id', array_column($data['items'], 'inventory_item_id'))->pluck('unit', 'id');
        $data['items'] = array_map(function ($line) use ($units) {
            if (! in_array($line['unit'], Units::compatible($units[$line['inventory_item_id']]), true)) {
                throw ValidationException::withMessages(['items' => 'One of the units does not match its item.']);
            }
            $base = Units::toBase($line['quantity'], $line['unit']);
            if ($base <= 0) {
                throw ValidationException::withMessages(['items' => 'One of the quantities is too small.']);
            }

            return ['inventory_item_id' => $line['inventory_item_id'], 'quantity' => $base, 'line_total' => round($line['quantity'] * $line['unit_price'], 2)];
        }, $data['items']);

        return response()->json($this->show($this->purchases->create($data, $request->user())), 201);
    }

    public function receive(Request $request, Purchase $purchase)
    {
        return $this->show($this->purchases->receive($purchase, $request->user()));
    }

    public function cancel(Request $request, Purchase $purchase)
    {
        return $this->show($this->purchases->cancel($purchase, $request->user()));
    }
}
