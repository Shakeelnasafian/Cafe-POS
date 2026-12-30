<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Route;

// Customers. The link to an order is private, so search engines must not list it.
Route::get('/', fn () => view('shop', ['shop' => Setting::values()]));
Route::get('/order/{token}', fn () => view('shop', ['shop' => Setting::values(), 'private' => true]))->where('token', '[A-Za-z0-9]{32}');

// Staff. The app handles its own pages below this address.
Route::view('/staff/{any?}', 'app')->where('any', '.*');
