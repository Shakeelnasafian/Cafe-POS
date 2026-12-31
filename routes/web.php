<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Route;

// Customers. The link to an order is private, and a cart or list of orders is only on the customer's phone, so search engines must not list them.
Route::get('/', fn () => view('shop', ['shop' => Setting::values()]));
foreach (['/cart', '/checkout', '/orders'] as $page) {
    Route::get($page, fn () => view('shop', ['shop' => Setting::values(), 'private' => true]));
}
Route::get('/order/{token}', fn () => view('shop', ['shop' => Setting::values(), 'private' => true]))->where('token', '[A-Za-z0-9]{32}');

// Staff. The app handles its own pages below this address.
Route::view('/staff/{any?}', 'app')->where('any', '.*');
