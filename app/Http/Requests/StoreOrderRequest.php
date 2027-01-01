<?php

namespace App\Http\Requests;

use App\Support\Mobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    /** The most of one item in an online order. More than this starts with a phone call. */
    public const MAX_EACH = 10;

    protected function prepareForValidation(): void
    {
        $this->merge(['customer_phone' => Mobile::normalize($this->input('customer_phone'))]);
    }

    public function rules(): array
    {
        return [
            'uuid' => 'required|uuid',
            'type' => 'required|in:delivery,pickup',
            'customer_name' => 'required|string|max:100',
            'customer_phone' => ['required', 'regex:'.Mobile::PATTERN],
            'address' => 'required_if:type,delivery|nullable|string|max:400',
            // Either the phone's location or an area from the list.
            'delivery_area_id' => [Rule::requiredIf($this->input('type') === 'delivery' && ! $this->filled('lat')), 'nullable', 'integer'],
            'lat' => 'nullable|required_with:lng|numeric|between:-90,90',
            'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
            // A box that people cannot see. Programs that fill in every box give themselves away.
            'website' => 'prohibited',
            'note' => 'nullable|string|max:255',
            'expected_total' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1|max:30',
            'items.*.type' => 'required|in:product,deal',
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:'.self::MAX_EACH,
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
            'website.prohibited' => 'We could not take this order online. Please call us.',
            'items.max' => 'An online order can hold up to 30 different items. Please call us for a larger order.',
            'items.*.quantity.max' => 'We take up to '.self::MAX_EACH.' of one item online. Please call us for a larger order.',
            'delivery_area_id.required' => 'Choose your area.',
        ];
    }
}
