<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Models\ActivityLog;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    public function index()
    {
        return ['data' => Supplier::withBalance()->orderBy('name')->get()->map(fn ($s) => $this->present($s))];
    }

    public function show(int $supplier)
    {
        $supplier = Supplier::withBalance()->findOrFail($supplier);

        return [
            'data' => $this->present($supplier),
            'purchases' => $supplier->purchases()->latest('purchase_date')->latest('id')->limit(100)->get(['id', 'purchase_date', 'supplier_invoice', 'status', 'total']),
            'payments' => $supplier->payments()->latest('paid_on')->latest('id')->limit(100)->get(['id', 'paid_on', 'amount', 'method', 'note', 'purchase_id']),
        ];
    }

    public function store(Request $request)
    {
        $supplier = Supplier::create($this->input($request));
        ActivityLog::record('supplier.created', "Added supplier {$supplier->name}", $supplier);

        return response()->json(['data' => $supplier], 201);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->input($request));
        ActivityLog::record('supplier.updated', "Updated supplier {$supplier->name}", $supplier);

        return ['data' => $supplier];
    }

    public function destroy(int $supplier)
    {
        $supplier = Supplier::withBalance()->findOrFail($supplier);
        if ($supplier->balance() != 0) {
            throw ValidationException::withMessages(['supplier' => "The balance with {$supplier->name} is not zero. Settle it first."]);
        }
        $supplier->delete();
        ActivityLog::record('supplier.deleted', "Deleted supplier {$supplier->name}", $supplier);

        return response()->noContent();
    }

    public function pay(Request $request, Supplier $supplier)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|gt:0|max:999999999',
            'method' => ['required', Rule::in(StoreSaleRequest::PAYMENT_METHODS)],
            'paid_on' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
            'purchase_id' => ['nullable', Rule::exists('purchases', 'id')->where('supplier_id', $supplier->id)],
        ]);
        $payment = $supplier->payments()->create($data + ['user_id' => $request->user()->id]);
        ActivityLog::record('supplier.paid', "Paid {$supplier->name} Rs {$payment->amount}", $supplier);

        return response()->json(['data' => $payment], 201);
    }

    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255', 'opening_balance' => 'nullable|numeric|between:-999999999,999999999',
        ]);
        $data['opening_balance'] ??= 0;

        return $data;
    }

    private function present(Supplier $supplier): array
    {
        return [
            ...$supplier->only('id', 'name', 'phone', 'address', 'opening_balance'),
            'purchased' => (float) $supplier->purchased, 'paid' => (float) $supplier->paid, 'balance' => $supplier->balance(),
        ];
    }
}
