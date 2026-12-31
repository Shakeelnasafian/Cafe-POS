<?php

namespace App\Providers;

use App\Models;
use App\Support\Mobile;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::preventLazyLoading($this->app->runningUnitTests());

        // Short, stable names in the database instead of class names.
        Relation::enforceMorphMap([
            'user' => Models\User::class,
            'variant' => Models\ProductVariant::class,
            'extra' => Models\Extra::class,
            'product' => Models\Product::class,
            'deal' => Models\Deal::class,
            'sale' => Models\Sale::class,
            'purchase' => Models\Purchase::class,
            'inventory_item' => Models\InventoryItem::class,
            'supplier' => Models\Supplier::class,
            'expense' => Models\Expense::class,
            'online_order' => Models\OnlineOrder::class,
        ]);

        foreach (config('permissions.roles.admin') as $ability) {
            Gate::define($ability, fn (Models\User $user) => $user->allows($ability));
        }

        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $valid) => $valid && $token->tokenable instanceof Models\User && $token->tokenable->is_active
        );

        // Mobile networks share addresses between customers, so this is generous; the phone number limit does the rest.
        RateLimiter::for('orders', fn ($request) => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('shop', fn ($request) => Limit::perMinute(240)->by($request->ip()));

        // Order numbers follow each other, so a stranger who knows a phone number must not be able to try them all.
        RateLimiter::for('find-order', fn ($request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perHour(20)->by('phone:'.Mobile::normalize(is_string($phone = $request->input('phone')) ? $phone : '')),
        ]);

        RateLimiter::for('login', fn ($request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('username')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
    }
}
