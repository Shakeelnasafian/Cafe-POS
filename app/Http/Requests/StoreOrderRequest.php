<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    /** Store every number as 03xxxxxxxxx, however it was typed. */
    protected function prepareForValidation(): void
    {
        $digits = preg_replace('/\D/', '', (string) $this->input('customer_phone'));
        $this->merge(['customer_phone' => preg_replace('/^(0092|92|0)?(?=3\d{9}$)/', '0', $digits)]);
    }

    public function rules(): array
    {
        return [
            'uuid' => 'required|uuid',
            'type' => 'required|in:delivery,pickup',
            'customer_name' => 'required|string|max:100',
            'customer_phone' => ['required', 'regex:/^03\d{9}$/'],
            'address' => 'required_if:type,delivery|nullable|string|max:400',
            // Either the phone's location or an area from the list.
            'delivery_area_id' => [Rule::requiredIf($this->input('type') === 'delivery' && ! $this->filled('lat')), 'nullable', 'integer'],
            'lat' => 'nullable|required_with:lng|numeric|between:-90,90',
            'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
            'note' => 'nullable|string|max:255',
            'expected_total' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1|max:30',
            'items.*.type' => 'required|in:product,deal',
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:50',
            'items.*.choices' => 'nullable|array|max:30',
            'items.*.choices.*' => 'array|max:100',
            'items.*.choices.*.*' => 'integer',
            'items.*.extras' => 'nullable|array|max:20',
            'items.*.extras.*.id' => 'required|integer',
            'items.*.extras.*.quantity' => 'nullable|integer|min:1|max:20',
        ];
    }

    public function messages(): array
    {
        return [
            'customer_phone.regex' => 'Enter a Pakistani mobile number, such as 0300 1234567.',
            'address.required_if' => 'Enter your address so the rider can find you.',
            'delivery_area_id.required' => 'Choose your area.',
        ];
    }
}
