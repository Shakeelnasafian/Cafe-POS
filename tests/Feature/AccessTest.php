<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_login_logout_and_inactive_users(): void
    {
        $user = $this->user('cashier');
        $login = fn ($password) => $this->postJson('/api/v1/login', ['username' => $user->username, 'password' => $password]);

        $login('wrong')->assertUnprocessable();
        $token = $login('password123')->assertOk()->assertJsonPath('user.role', 'cashier')->json('token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $login('password123')->assertUnprocessable();
    }

    public function test_repeated_wrong_passwords_are_slowed_down(): void
    {
        foreach (range(1, 5) as $_) {
            $this->postJson('/api/v1/login', ['username' => 'x', 'password' => 'y'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/login', ['username' => 'x', 'password' => 'y'])->assertTooManyRequests();
    }

    public function test_role_matrix(): void
    {
        $range = 'from=2026-01-01&to=2026-01-31';
        $matrix = [
            // path => [admin, manager, cashier, inventory_manager]
            'catalog' => [200, 200, 200, 200],
            'sales' => [200, 200, 200, 403],
            'products' => [200, 200, 403, 403],
            'deals' => [200, 200, 403, 403],
            'recipes' => [200, 200, 403, 200],
            'inventory' => [200, 200, 403, 200],
            'suppliers' => [200, 200, 403, 200],
            'purchases' => [200, 200, 403, 200],
            'expenses' => [200, 200, 403, 403],
            'dashboard' => [200, 200, 403, 200],
            "reports/profit-loss?$range" => [200, 200, 403, 403],
            "reports/chicken?$range" => [200, 200, 403, 200],
            'settings' => [200, 200, 403, 403],
            'activity' => [200, 200, 403, 403],
            'users' => [200, 403, 403, 403],
            'backups' => [200, 403, 403, 403],
        ];
        foreach (['admin', 'manager', 'cashier', 'inventory_manager'] as $i => $role) {
            $this->actAs($role);
            foreach ($matrix as $path => $expected) {
                $this->assertSame($expected[$i], $this->getJson("/api/v1/$path")->status(), "$role GET $path");
            }
        }
        $this->app['auth']->forgetGuards();
    }

    public function test_everything_needs_a_login(): void
    {
        foreach (['me', 'catalog', 'sales', 'reports/products', 'backups'] as $path) {
            $this->getJson("/api/v1/$path")->assertUnauthorized();
        }
    }

    public function test_costs_are_hidden_from_cashiers_and_inventory_managers_see_no_sales_figures(): void
    {
        $item = $this->item('Drink', 'bottle', 10, 60);
        $variant = $this->variant('Drink', 100, [$item->id => 1]);
        $this->actAs('cashier');
        $id = $this->postJson('/api/v1/sales', $this->salePayload([['type' => 'product', 'id' => $variant->id, 'quantity' => 1]]))->json('data.id');
        foreach (['catalog', 'sales', "sales/$id"] as $path) {
            $body = $this->getJson("/api/v1/$path")->assertOk()->getContent();
            $this->assertStringNotContainsString('cost', $body, $path);
            $this->assertStringNotContainsString('purchase_price', $body, $path);
        }
        $this->actAs('inventory_manager');
        $this->getJson('/api/v1/dashboard')->assertJsonMissingPath('today')->assertJsonPath('inventory.items', 1);
    }

    public function test_the_last_admin_cannot_be_switched_off(): void
    {
        $admin = $this->actAs('admin');
        $body = ['name' => 'A', 'username' => $admin->username, 'role' => 'admin', 'is_active' => false];
        $this->putJson("/api/v1/users/{$admin->id}", $body)->assertUnprocessable();
        $this->user('admin');
        $this->putJson("/api/v1/users/{$admin->id}", ['role' => 'manager', 'is_active' => true] + $body)->assertOk();
    }

    public function test_only_admin_can_change_the_short_stock_rule(): void
    {
        $body = ['business_name' => 'Cafe', 'invoice_prefix' => 'C-', 'paper_size' => '58mm', 'day_starts_at' => 5, 'block_short_stock' => true];
        $this->actAs('manager');
        $this->putJson('/api/v1/settings', $body)->assertOk()->assertJsonPath('data.business_name', 'Cafe');
        $this->assertFalse(Setting::read('block_short_stock'));
        $this->actAs('admin');
        $this->putJson('/api/v1/settings', $body)->assertOk();
        $this->assertTrue(Setting::read('block_short_stock'));
        $this->assertSame(2, ActivityLog::where('action', 'settings.updated')->count());
    }

    public function test_each_visitor_behind_cloudflare_is_told_apart(): void
    {
        putenv('TRUSTED_PROXIES=*');
        $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = '*';
        $_SERVER['REMOTE_ADDR'] = '172.18.0.1';
        config(['trustedproxy' => require config_path('trustedproxy.php')]);
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
        Route::get('/who', fn () => request()->ip());
        $from = fn (string $chain) => $this->call('GET', '/who', server: ['REMOTE_ADDR' => '172.18.0.1', 'HTTP_X_FORWARDED_FOR' => $chain])->getContent();

        $this->assertSame('39.40.1.2', $from('39.40.1.2, 172.68.10.20'));
        // An address the visitor made up is not believed.
        $this->assertSame('39.40.1.2', $from('1.1.1.1, 39.40.1.2, 172.68.10.20'));
        $this->assertSame('39.40.1.2', $from('39.40.1.2'));
    }
}
