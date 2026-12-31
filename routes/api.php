<?php

use App\Http\Controllers\Api;
use App\Http\Middleware\SaveOnce;
use Illuminate\Support\Facades\Route;

/** The staff app and, later, the mobile and customer apps all use this API. Abilities: config/permissions.php */
Route::prefix('v1')->group(function () {
    Route::post('login', [Api\AuthController::class, 'login'])->middleware('throttle:login');

    // Public: the customer shop.
    Route::get('shop', [Api\ShopController::class, 'show'])->middleware('throttle:shop');
    Route::get('shop/orders/{order:token}', [Api\ShopController::class, 'track'])->middleware('throttle:shop');
    Route::post('shop/distance', [Api\ShopController::class, 'distance'])->middleware('throttle:shop');
    Route::post('shop/place', [Api\ShopController::class, 'place'])->middleware('throttle:shop');
    Route::post('shop/orders', [Api\ShopController::class, 'order'])->middleware('throttle:orders');
    Route::post('shop/orders/mine', [Api\ShopController::class, 'mine'])->middleware('throttle:shop');
    Route::post('shop/orders/find', [Api\ShopController::class, 'find'])->middleware('throttle:find-order');

    Route::middleware(['auth:sanctum', SaveOnce::class])->group(function () {
        Route::get('me', [Api\AuthController::class, 'me']);
        Route::post('logout', [Api\AuthController::class, 'logout']);
        Route::put('me/password', [Api\AuthController::class, 'password']);

        Route::get('catalog', Api\CatalogController::class)->middleware('can:catalog.view');

        Route::middleware('can:sales.view')->group(function () {
            Route::get('sales', [Api\SaleController::class, 'index']);
            Route::get('sales/{sale}', [Api\SaleController::class, 'show']);
            Route::get('sales/{sale}/pdf', [Api\SaleController::class, 'pdf']);
        });
        Route::post('sales', [Api\SaleController::class, 'store'])->middleware('can:sales.create');
        Route::post('sales/{sale}/cancel', [Api\SaleController::class, 'cancel'])->middleware('can:sales.cancel');

        Route::middleware('can:orders.view')->group(function () {
            Route::get('orders', [Api\OrderController::class, 'index']);
            Route::get('orders/waiting', [Api\OrderController::class, 'waiting']);
        });
        Route::middleware('can:orders.manage')->group(function () {
            Route::put('orders/taking', [Api\OrderController::class, 'taking']);
            Route::post('orders/{order}/accept', [Api\OrderController::class, 'accept']);
            Route::post('orders/{order}/reject', [Api\OrderController::class, 'reject']);
            Route::post('orders/{order}/advance', [Api\OrderController::class, 'advance']);
        });
        Route::middleware('can:areas.manage')->group(function () {
            Route::get('delivery-areas', [Api\OrderController::class, 'areas']);
            Route::post('delivery-areas', [Api\OrderController::class, 'saveArea']);
            Route::put('delivery-areas/{area}', [Api\OrderController::class, 'saveArea']);
            Route::delete('delivery-areas/{area}', [Api\OrderController::class, 'destroyArea']);
        });

        Route::middleware('can:products.manage')->group(function () {
            Route::apiResource('categories', Api\CategoryController::class)->except('show');
            Route::apiResource('products', Api\ProductController::class)->except('show');
            Route::post('products/{product}/image', [Api\ProductController::class, 'image']);
            Route::apiResource('extras', Api\ExtraController::class)->except('show');
        });
        Route::middleware('can:deals.manage')->group(function () {
            Route::apiResource('deals', Api\DealController::class)->except('show');
            Route::post('deals/{deal}/image', [Api\DealController::class, 'image']);
        });
        Route::middleware('can:recipes.manage')->group(function () {
            Route::get('recipes', [Api\RecipeController::class, 'index']);
            Route::put('recipes/{type}/{id}', [Api\RecipeController::class, 'update'])->whereIn('type', ['variant', 'extra'])->whereNumber('id');
        });

        Route::middleware('can:inventory.view')->group(function () {
            Route::get('inventory', [Api\InventoryController::class, 'index']);
            Route::get('inventory/{item}', [Api\InventoryController::class, 'show']);
            Route::get('stock-movements', [Api\InventoryController::class, 'movements']);
        });
        Route::middleware('can:inventory.manage')->group(function () {
            Route::post('inventory', [Api\InventoryController::class, 'store']);
            Route::put('inventory/{item}', [Api\InventoryController::class, 'update']);
            Route::delete('inventory/{item}', [Api\InventoryController::class, 'destroy']);
            Route::post('inventory/{item}/adjust', [Api\InventoryController::class, 'adjust']);
        });

        Route::middleware('can:purchases.manage')->group(function () {
            Route::apiResource('suppliers', Api\SupplierController::class);
            Route::post('suppliers/{supplier}/payments', [Api\SupplierController::class, 'pay']);
            Route::apiResource('purchases', Api\PurchaseController::class)->only('index', 'show', 'store');
            Route::post('purchases/{purchase}/receive', [Api\PurchaseController::class, 'receive']);
            Route::post('purchases/{purchase}/cancel', [Api\PurchaseController::class, 'cancel']);
        });

        Route::middleware('can:expenses.manage')->group(function () {
            Route::apiResource('expenses', Api\ExpenseController::class)->except('show');
            Route::get('expense-categories', [Api\ExpenseController::class, 'categories']);
            Route::post('expense-categories', [Api\ExpenseController::class, 'saveCategory']);
            Route::put('expense-categories/{category}', [Api\ExpenseController::class, 'saveCategory']);
            Route::delete('expense-categories/{category}', [Api\ExpenseController::class, 'destroyCategory']);
        });

        Route::get('dashboard', [Api\ReportController::class, 'dashboard'])->middleware('can:dashboard.view');
        // Each report checks its own ability, because stock reports are open to more roles.
        Route::get('reports/{report}', [Api\ReportController::class, 'show']);
        Route::get('reports/{report}/export', [Api\ReportController::class, 'export']);

        Route::apiResource('users', Api\UserController::class)->only('index', 'store', 'update')->middleware('can:users.manage');
        Route::get('activity', [Api\UserController::class, 'activity'])->middleware('can:activity.view');
        Route::middleware('can:settings.manage')->group(function () {
            Route::get('settings', [Api\SettingController::class, 'show']);
            Route::put('settings', [Api\SettingController::class, 'update']);
            Route::post('settings/test-alert', [Api\SettingController::class, 'testAlert'])->middleware('throttle:5,1');
        });
        Route::middleware('can:backups.manage')->group(function () {
            Route::get('backups', [Api\BackupController::class, 'index']);
            Route::post('backups', [Api\BackupController::class, 'store']);
            Route::post('backups/upload', [Api\BackupController::class, 'upload']);
            Route::get('backups/{name}', [Api\BackupController::class, 'download']);
            Route::post('backups/{name}/restore', [Api\BackupController::class, 'restore']);
        });
    });
});
