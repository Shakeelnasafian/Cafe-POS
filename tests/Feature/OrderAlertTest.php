<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use App\Models\Setting;
use App\Services\OrderAlerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderAlertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::write(['online_enabled' => true, 'online_opens' => '00:00', 'online_closes' => '00:00', 'alert_email' => 'cafe@example.com', 'brevo_key' => 'secret-key']);
    }

    private function place(array $extra = [])
    {
        $drink = $this->variant('Drink', 100);

        return $this->postJson('/api/v1/shop/orders', $extra + [
            'uuid' => (string) Str::uuid(), 'type' => 'pickup', 'customer_name' => 'Ali <b>', 'customer_phone' => '0300-1234567',
            'items' => [['type' => 'product', 'id' => $drink->id, 'quantity' => 3]],
        ])->assertCreated();
    }

    public function test_a_new_order_is_emailed_once_and_apart_from_ordering(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $this->place(['note' => 'Less ice']);
        Http::assertNothingSent();

        app(OrderAlerts::class)->sendWaiting();
        app(OrderAlerts::class)->sendWaiting();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('api-key', 'secret-key') && $r['to'] === [['email' => 'cafe@example.com']]
            && $r['subject'] === 'New order W-0001: Rs 300, pickup'
            && Str::containsAll($r['htmlContent'], ['Ali &lt;b&gt;', '03001234567', 'Less ice', '3x Drink', 'Rs 300']));
    }

    public function test_a_failed_email_is_tried_again_and_the_reason_is_shown(): void
    {
        Http::fake(['api.brevo.com/*' => Http::sequence()
            ->push(['code' => 'unauthorized', 'message' => 'Key not found'], 401)
            ->pushFailedConnection()
            ->push(['messageId' => 'x'], 201)]);
        $this->place();
        $this->actAs('admin');
        app(OrderAlerts::class)->sendWaiting();
        $this->getJson('/api/v1/settings')->assertJsonPath('alerts.problem', 'Brevo refused the email: Key not found');
        app(OrderAlerts::class)->sendWaiting();
        $this->getJson('/api/v1/settings')->assertJsonPath('alerts.problem', 'Brevo could not be reached.');
        $this->assertNull(OnlineOrder::sole()->emailed_at);
        app(OrderAlerts::class)->sendWaiting();
        $this->getJson('/api/v1/settings')->assertJsonPath('alerts.problem', null);
        $this->assertNotNull(OnlineOrder::sole()->emailed_at);
    }

    public function test_nothing_is_sent_for_old_orders_or_when_emails_are_off(): void
    {
        Http::fake();
        $this->place();
        $this->travel(3)->hours();
        app(OrderAlerts::class)->sendWaiting();
        Setting::write(['alert_email' => null]);
        $this->place();
        app(OrderAlerts::class)->sendWaiting();
        Http::assertNothingSent();
    }

    public function test_the_key_is_encrypted_and_never_leaves_the_server(): void
    {
        $this->assertStringNotContainsString('secret-key', DB::table('settings')->where('key', 'brevo_key')->value('value'));
        $this->actAs('admin');
        $settings = $this->getJson('/api/v1/settings')->assertJsonPath('alerts.has_key', true)->assertJsonMissingPath('data.brevo_key')->json('data');
        $this->getJson('/api/v1/catalog')->assertOk()->assertJsonMissingPath('settings.brevo_key');

        // An empty box keeps the key; only an admin can change it.
        $this->putJson('/api/v1/settings', ['brevo_key' => '', 'whatsapp_number' => '+92 345 4047738'] + $settings)->assertOk()->assertJsonPath('data.whatsapp_number', '03454047738');
        $this->assertSame('secret-key', Setting::secret('brevo_key'));
        $this->getJson('/api/v1/shop')->assertJsonPath('shop.whatsapp', '03454047738')->assertDontSee('cafe@example.com');
        $this->putJson('/api/v1/settings', ['whatsapp_number' => '12345'] + $settings)->assertJsonValidationErrors('whatsapp_number');
        $this->actAs('manager');
        $this->putJson('/api/v1/settings', ['brevo_key' => 'other'] + $settings)->assertOk();
        $this->assertSame('secret-key', Setting::secret('brevo_key'));
        $this->actAs('admin');
        $this->putJson('/api/v1/settings', ['brevo_key' => 'other'] + $settings)->assertOk();
        $this->assertSame('other', Setting::secret('brevo_key'));
    }

    public function test_the_test_email_says_what_is_wrong(): void
    {
        Http::fake(['api.brevo.com/*' => Http::sequence()->push(['messageId' => 'x'], 201)->push(['message' => 'Sender is not valid'], 400)]);
        $this->actAs('admin');
        $this->postJson('/api/v1/settings/test-alert')->assertOk()->assertJson(['sent_to' => 'cafe@example.com']);
        $this->postJson('/api/v1/settings/test-alert')->assertUnprocessable()->assertJsonPath('message', 'Brevo refused the email: Sender is not valid');
        Setting::write(['alert_email' => null]);
        $this->postJson('/api/v1/settings/test-alert')->assertUnprocessable();
        $this->actAs('cashier');
        $this->postJson('/api/v1/settings/test-alert')->assertForbidden();
    }
}
