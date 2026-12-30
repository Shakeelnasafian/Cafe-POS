<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public const PAYMENT_METHODS = ['cash', 'card', 'easypaisa', 'jazzcash', 'bank', 'other'];

    public function rules(): array
    {
        return [
            'uuid' => 'required|uuid',
            'offline' => 'boolean',
            'offline_ref' => 'nullable|string|max:30',
            'cashier_id' => 'nullable|integer',
            'sold_at' => 'nullable|date',
            'order_type' => ['nullable', Rule::in(['dine_in', 'takeaway', 'delivery'])],
            'customer_name' => 'nullable|string|max:100',
            'customer_phone' => 'nullable|string|max:30',
            'note' => 'nullable|string|max:255',
            'discount_type' => ['nullable', Rule::in(['fixed', 'percent'])],
            'discount_value' => ['nullable', 'numeric', 'min:0', $this->input('discount_type') === 'percent' ? 'max:100' : 'max:9999999'],
            'payment_method' => ['required', Rule::in(self::PAYMENT_METHODS)],
            'payment_reference' => 'nullable|string|max:100',
            'amount_received' => 'nullable|numeric|min:0|max:99999999',
            'expected_total' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1|max:100',
            'items.*.type' => ['required', Rule::in(['product', 'deal'])],
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
            'items.*.unit_price' => 'nullable|numeric|min:0|max:9999999',
            'items.*.choices' => 'nullable|array|max:30',
            'items.*.choices.*' => 'array|max:100',
            'items.*.choices.*.*' => 'integer',
            'items.*.extras' => 'nullable|array|max:20',
            'items.*.extras.*.id' => 'required|integer',
            'items.*.extras.*.quantity' => 'nullable|integer|min:1|max:20',
        ];
    }
}
