<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function show()
    {
        return ['data' => Setting::values()];
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:100',
            'business_address' => 'nullable|string|max:255',
            'business_phone' => 'nullable|string|max:50',
            'bill_footer' => 'nullable|string|max:255',
            'invoice_prefix' => 'required|string|max:10|regex:/^[A-Za-z0-9-]+$/',
            'paper_size' => 'required|in:58mm,80mm,a6,a5,a4',
            'day_starts_at' => 'required|integer|between:0,12',
            'block_short_stock' => 'required|boolean',
            'online_opens' => 'sometimes|required|date_format:H:i',
            'online_closes' => 'sometimes|required|date_format:H:i',
            'shop_location' => ['nullable', 'string', 'regex:/^-?\d{1,2}(\.\d+)?, ?-?\d{1,3}(\.\d+)?$/'],
            'find_place_names' => 'sometimes|required|boolean',
            'delivery_max_km' => 'sometimes|required|numeric|min:0.1|max:100',
            'delivery_road_extra' => 'sometimes|required|integer|min:0|max:100',
            'delivery_per_km' => 'sometimes|required|numeric|min:0|max:9999',
            'free_delivery_km' => 'sometimes|required|numeric|min:0|max:100',
            'free_delivery_from' => 'sometimes|required|numeric|min:0|max:999999',
            'night_starts' => 'sometimes|required|date_format:H:i',
            'night_ends' => 'sometimes|required|date_format:H:i',
        ], ['shop_location.regex' => 'Write the cafe location as two numbers from Google Maps, such as 34.012345, 71.123456.']);
        // Admin decides whether short stock stops a sale.
        if (! $request->user()->allows('users.manage')) {
            unset($data['block_short_stock']);
        }
        Setting::write($data);
        ActivityLog::record('settings.updated', 'Changed settings');

        return $this->show();
    }
}
