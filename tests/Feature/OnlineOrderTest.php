<?php

namespace Tests\Feature;

use App\Models\DeliveryArea;
use App\Models\InventoryItem;
use App\Models\OnlineOrder;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\Setting;
use App\Services\ReportService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class OnlineOrderTest extends TestCase
{
    private InventoryItem $bottle;

    private ProductVariant $drink;

    private DeliveryArea $near;

    private DeliveryArea $far;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 14:00');
        Setting::write(['online_enabled' => true, 'online_opens' => '11:00', 'online_closes' => '02:00', 'night_starts' => '19:00', 'night_ends' => '06:00', 'free_delivery_from' => 200]);
        $this->bottle = $this->item('Drink', 'bottle', 10, 60);
        $this->drink = $this->variant('Drink', 100, [$this->bottle->id => 1]);
        $this->near = DeliveryArea::create(['name' => 'Near', 'km' => 2]);
        $this->far = DeliveryArea::create(['name' => 'Far', 'km' => 3]);
    }

    private function order(array $extra = []): array
    {
        return $extra + [
            'uuid' => (string) Str::uuid(), 'type' => 'delivery', 'customer_name' => 'Ali', 'customer_phone' => '0300-1234567',
            'address' => 'House 1, Street 2', 'delivery_area_id' => $this->near->id,
            'items' => [['type' => 'product', 'id' => $this->drink->id, 'quantity' => 3]],
        ];
    }

    private function place(array $extra = [])
    {
        return $this->postJson('/api/v1/shop/orders', $this->order($extra));
    }

    public function test_delivery_is_free_nearby_in_the_day_and_paid_far_away_or_at_night(): void
    {
        $this->place()->assertCreated()->assertJsonPath('data.delivery_charge', 0)->assertJsonPath('data.total', 300);
        $this->place(['delivery_area_id' => $this->far->id])->assertJsonPath('data.delivery_charge', 150)->assertJsonPath('data.total', 450);
        Carbon::setTestNow('2026-03-11 01:00');
        $this->place(['customer_phone' => '03001234568'])->assertJsonPath('data.delivery_charge', 100);
        $this->place(['customer_phone' => '03001234568', 'type' => 'pickup', 'address' => null, 'delivery_area_id' => null])->assertJsonPath('data.delivery_charge', 0);
        $this->getJson('/api/v1/shop')->assertJsonPath('areas.0.charge', 100)->assertJsonPath('areas.1.charge', 150)->assertJsonPath('shop.open', true);
    }

    public function test_the_charge_follows_the_customers_location(): void
    {
        // Before the owner sets where the cafe is, there is nothing to measure from.
        $this->getJson('/api/v1/shop')->assertJsonPath('shop.can_locate', false);
        $this->postJson('/api/v1/shop/distance', ['lat' => 34.0, 'lng' => 71.0])->assertUnprocessable();

        Setting::write(['shop_location' => '34.000000,71.000000', 'delivery_road_extra' => 0, 'delivery_max_km' => 5]);
        $this->getJson('/api/v1/shop')->assertJsonPath('shop.can_locate', true);
        // One degree of latitude is 111.2 km.
        $near = ['lat' => 34.0 + 1.5 / 111.195, 'lng' => 71.0];
        $far = ['lat' => 34.0, 'lng' => 71.0 + 3 / (111.195 * cos(deg2rad(34)))];
        $this->postJson('/api/v1/shop/distance', $near)->assertOk()->assertJson(['km' => 1.5, 'charge' => 0, 'small_charge' => 75]);
        $this->postJson('/api/v1/shop/distance', $far)->assertJson(['km' => 3, 'charge' => 150, 'small_charge' => 150]);

        $token = $this->place($far + ['delivery_area_id' => null])->assertCreated()->assertJsonPath('data.delivery_charge', 150)->json('data.token');
        $this->assertSame([34.0, 3.0], [OnlineOrder::sole()->lat, OnlineOrder::sole()->km]);
        $this->assertStringNotContainsString('71.0', $this->getJson("/api/v1/shop/orders/$token")->getContent());
        $this->actAs('cashier');
        $this->getJson('/api/v1/orders')->assertJsonPath('data.0.km', 3);
        // Location wins over an area, so nobody can pick a nearer one.
        $this->place($far + ['delivery_area_id' => $this->near->id])->assertJsonPath('data.delivery_charge', 150);

        Setting::write(['delivery_road_extra' => 30]);
        $this->postJson('/api/v1/shop/distance', $far)->assertJson(['km' => 3.9, 'charge' => 195]);
        $tooFar = ['lat' => 34.1, 'lng' => 71.0];
        $this->postJson('/api/v1/shop/distance', $tooFar)->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->place($tooFar + ['delivery_area_id' => null])->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->place(['lat' => 34.0, 'delivery_area_id' => null])->assertUnprocessable();
    }

    public function test_a_small_order_is_taken_but_pays_for_delivery(): void
    {
        $small = ['items' => [['type' => 'product', 'id' => $this->drink->id, 'quantity' => 1]]];
        $this->place($small)->assertCreated()->assertJsonPath('data.delivery_charge', 100);
        $this->place(['delivery_area_id' => $this->far->id] + $small)->assertJsonPath('data.delivery_charge', 150);
        $this->place(['type' => 'pickup', 'address' => null, 'delivery_area_id' => null] + $small)->assertJsonPath('data.delivery_charge', 0);
        $this->place(['customer_phone' => '03001234568', 'items' => [['type' => 'product', 'id' => $this->drink->id, 'quantity' => 2]]])->assertJsonPath('data.delivery_charge', 0);
    }

    public function test_the_whole_journey_from_order_to_money(): void
    {
        $token = $this->place(['delivery_area_id' => $this->far->id])->json('data.token');
        $id = OnlineOrder::sole()->id;
        $this->assertSame(10.0, $this->bottle->fresh()->stock, 'an unconfirmed order never touches stock');

        $this->actAs('cashier');
        $this->getJson('/api/v1/orders/waiting')->assertJsonPath('waiting', 1);
        $this->postJson("/api/v1/orders/$id/accept")->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->postJson("/api/v1/orders/$id/accept")->assertUnprocessable();
        $this->assertSame(7.0, $this->bottle->fresh()->stock);

        $sale = Sale::sole();
        $this->assertSame(['pending', 'online', 450.0, 150.0], [$sale->status, $sale->source, $sale->total, $sale->delivery_charge]);
        $day = '2026-03-10';
        $this->assertSame(0.0, app(ReportService::class)->profit($day, $day)['sales'], 'cash on delivery is not income yet');

        $this->postJson("/api/v1/orders/$id/advance")->assertJsonPath('data.status', 'on_the_way');
        $this->getJson("/api/v1/shop/orders/$token")->assertJsonPath('data.status', 'on_the_way');
        $this->postJson("/api/v1/orders/$id/advance")->assertJsonPath('data.status', 'completed');
        $this->postJson("/api/v1/orders/$id/advance")->assertUnprocessable();

        $profit = app(ReportService::class)->profit($day, $day);
        $this->assertSame([300.0, 150.0, 450.0, 180.0, 270.0], [$profit['gross'], $profit['delivery'], $profit['sales'], $profit['cost'], $profit['profit']]);
        $this->assertSame(7.0, $this->bottle->fresh()->stock);
    }

    public function test_refused_at_the_door_becomes_wastage(): void
    {
        $token = $this->place()->json('data.token');
        $this->actAs('admin');
        $this->postJson('/api/v1/orders/'.OnlineOrder::sole()->id.'/accept')->assertOk();
        $this->postJson('/api/v1/sales/'.Sale::sole()->id.'/cancel', ['reason' => 'Refused', 'food_made' => true])->assertOk();
        $this->getJson("/api/v1/shop/orders/$token")->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(7.0, $this->bottle->fresh()->stock);
        $today = now()->toDateString();
        $this->assertSame(180.0, app(ReportService::class)->profit($today, $today)['wastage']);
        $this->postJson('/api/v1/orders/'.OnlineOrder::sole()->id.'/advance')->assertUnprocessable();
    }

    public function test_rejecting_leaves_no_sale(): void
    {
        $token = $this->place()->json('data.token');
        $this->actAs('cashier');
        $this->postJson('/api/v1/orders/'.OnlineOrder::sole()->id.'/reject', ['reason' => 'No answer on the phone'])->assertOk();
        $this->getJson("/api/v1/shop/orders/$token")->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', 'No answer on the phone');
        $this->assertSame(0, Sale::count());
    }

    public function test_the_price_agreed_when_ordering_stands(): void
    {
        $this->place();
        $this->drink->update(['price' => 150]);
        $this->actAs('cashier');
        $this->postJson('/api/v1/orders/'.OnlineOrder::sole()->id.'/accept')->assertOk();
        $this->assertSame(300.0, Sale::sole()->total);
    }

    public function test_a_customer_cannot_choose_the_price_or_order_twice_by_accident(): void
    {
        $body = $this->order(['items' => [['type' => 'product', 'id' => $this->drink->id, 'quantity' => 3, 'unit_price' => 1]], 'delivery_charge' => 0, 'source' => 'pos']);
        $first = $this->postJson('/api/v1/shop/orders', $body)->assertCreated()->assertJsonPath('data.total', 300)->json('data.token');
        $this->postJson('/api/v1/shop/orders', $body)->assertOk()->assertJsonPath('data.token', $first);
        $this->assertSame(1, OnlineOrder::count());
        $this->place(['expected_total' => 1])->assertConflict();
    }

    public function test_orders_that_cannot_be_served_are_refused(): void
    {
        $this->place(['customer_phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('customer_phone');
        $this->place(['address' => ''])->assertJsonValidationErrors('address');
        $this->place(['delivery_area_id' => null])->assertJsonValidationErrors('delivery_area_id');
        Setting::write(['online_enabled' => false]);
        $this->place()->assertJsonValidationErrors('shop');
        Setting::write(['online_enabled' => true]);
        Carbon::setTestNow('2026-03-10 05:00');
        $this->place()->assertJsonValidationErrors('shop');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_one_phone_number_cannot_flood_the_kitchen(): void
    {
        foreach (range(1, 3) as $_) {
            $this->place()->assertCreated();
        }
        // The same number written differently.
        $this->place(['customer_phone' => '+92 300 1234567'])->assertJsonValidationErrors('customer_phone');
    }

    public function test_public_pages_show_nothing_private(): void
    {
        $token = $this->place()->json('data.token');
        $menu = $this->getJson('/api/v1/shop')->assertOk()->getContent();
        foreach (['cost', 'purchase_price', 'block_short_stock', 'invoice_prefix'] as $word) {
            $this->assertStringNotContainsString($word, $menu);
        }
        $tracking = $this->getJson("/api/v1/shop/orders/$token")->getContent();
        $this->assertStringNotContainsString('03001234567', $tracking);
        $this->assertStringNotContainsString('House 1', $tracking);
        $this->getJson('/api/v1/shop/orders/'.OnlineOrder::sole()->id)->assertNotFound();
        $this->getJson('/api/v1/orders')->assertUnauthorized();
    }

    public function test_a_phone_sees_the_orders_it_remembers_and_nothing_private(): void
    {
        $first = $this->place()->json('data.token');
        $second = $this->place()->json('data.token');
        $this->place();
        $mine = $this->postJson('/api/v1/shop/orders/mine', ['tokens' => [$first, $second, str_repeat('x', 32)]])->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.token', $second)->assertJsonPath('data.1.token', $first);
        $this->assertStringNotContainsString('03001234567', $mine->getContent());
        $this->assertStringNotContainsString('House 1', $mine->getContent());
        $this->postJson('/api/v1/shop/orders/mine', ['tokens' => array_fill(0, 31, $first)])->assertUnprocessable();
    }

    public function test_an_order_is_found_only_with_its_number_and_phone_number(): void
    {
        $token = $this->place()->json('data.token');
        $number = OnlineOrder::sole()->number();
        $find = fn ($number, $phone) => $this->postJson('/api/v1/shop/orders/find', compact('number', 'phone'));
        $found = $find(strtolower($number), '+92 300 1234567')->assertOk()->assertJsonPath('data.token', $token);
        $this->assertStringNotContainsString('House 1', $found->getContent());
        $find($number, '0300 7654321')->assertJsonValidationErrors('number');
        $find('W-9999', '0300 1234567')->assertJsonValidationErrors('number');
        $find('W', '0300 1234567')->assertJsonValidationErrors('number');
    }

    public function test_order_numbers_cannot_be_guessed_for_a_known_phone_number(): void
    {
        $this->place();
        foreach (range(1, 20) as $i) {
            // From a new address each time.
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->postJson('/api/v1/shop/orders/find', ['number' => (string) (100 + $i), 'phone' => '0300 1234567'])->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->postJson('/api/v1/shop/orders/find', ['number' => '1', 'phone' => '+923001234567'])->assertTooManyRequests();
    }

    public function test_who_can_handle_orders(): void
    {
        $this->place();
        $id = OnlineOrder::sole()->id;
        $this->actAs('manager');
        $this->getJson('/api/v1/orders')->assertOk();
        $this->postJson("/api/v1/orders/$id/accept")->assertForbidden();
        $this->postJson('/api/v1/delivery-areas', ['name' => 'New', 'km' => 4.5])->assertCreated();
        $this->actAs('inventory_manager');
        $this->getJson('/api/v1/orders')->assertForbidden();
        $this->actAs('cashier');
        $this->putJson('/api/v1/orders/taking', ['enabled' => false])->assertOk();
        $this->assertFalse(Setting::read('online_enabled'));
        $this->postJson('/api/v1/delivery-areas', ['name' => 'X', 'km' => 1])->assertForbidden();
    }

    public function test_the_cart_and_checkout_have_their_own_address_and_are_not_listed_by_search_engines(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertDontSee('noindex');
        $this->get('/cart')->assertOk()->assertSee('noindex');
        $this->get('/checkout')->assertOk()->assertSee('noindex');
        $this->get('/orders')->assertOk()->assertSee('noindex');
    }

    public function test_the_village_is_looked_up_within_the_rules_of_the_map_service(): void
    {
        Setting::write(['shop_location' => '34.000000,71.000000', 'delivery_max_km' => 5]);
        Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()
            ->push(['address' => ['hamlet' => 'Kandi', 'village' => 'Mandani', 'county' => 'Charsadda Tehsil']])
            ->push(['address' => ['town' => 'Charsadda']])
            ->push('blocked', 403)]);
        $name = fn (float $lat, float $lng = 71.0) => $this->postJson('/api/v1/shop/place', compact('lat', 'lng'));

        $name(34.0101234)->assertOk()->assertExactJson(['name' => 'Kandi, Mandani']);
        // A rounded position, and an agent of our own.
        Http::assertSent(fn ($r) => $r['lat'] === '34.010' && $r->hasHeader('User-Agent', 'cafe-online-ordering/1.0'));
        // The same place again comes from our own copy; another place in the same second is not asked for.
        $name(34.0100001)->assertJson(['name' => 'Kandi, Mandani']);
        $name(34.02)->assertOk()->assertJson(['name' => null]);
        Http::assertSentCount(1);
        Carbon::setTestNow(now()->addSeconds(3));
        $name(34.02)->assertJson(['name' => 'Charsadda']);
        // Refused: no error for the customer, and no more requests for an hour.
        Carbon::setTestNow(now()->addSeconds(3));
        $name(34.015)->assertOk()->assertJson(['name' => null]);
        Carbon::setTestNow(now()->addMinutes(5));
        $name(34.016)->assertOk()->assertJson(['name' => null]);
        Http::assertSentCount(3);
        // Never for places we do not deliver to, nor when switched off.
        $name(35.0)->assertUnprocessable();
        Cache::flush();
        Setting::write(['find_place_names' => false]);
        $name(34.03)->assertOk()->assertJson(['name' => null]);
        Http::assertSentCount(3);
    }

    public function test_the_page_carries_the_menu_and_a_link_preview(): void
    {
        $page = $this->get('/')->assertOk()->assertSee('og:image', false)->getContent();
        preg_match('~id="shop-data">(.*?)</script>~s', $page, $found);
        $this->assertSame($this->getJson('/api/v1/shop')->json(), json_decode($found[1], true));
        $this->get('/about-us')->assertNotFound()->assertSee('Back to the menu');
    }

    public function test_orders_that_are_too_large_or_malformed_get_plain_words(): void
    {
        $item = ['type' => 'product', 'id' => $this->drink->id, 'quantity' => 11];
        $this->place(['items' => [$item]])->assertStatus(422)->assertJsonPath('message', 'We take up to 10 of one item online. Please call us for a larger order.');
        $this->place(['customer_phone' => ['a']])->assertStatus(422)->assertJsonValidationErrors('customer_phone');
    }

    public function test_fake_orders_are_limited_without_stopping_good_customers(): void
    {
        $big = ['items' => [['type' => 'product', 'id' => $this->drink->id, 'quantity' => 10]]];
        Setting::write(['online_max_total' => 1000]);
        $this->place($big)->assertCreated();
        Setting::write(['online_max_total' => 999]);
        $this->place($big)->assertUnprocessable()->assertJsonPath('message', 'Online orders go up to Rs 999 of food. Please call us for a larger order.');
        $this->place(['website' => 'http://x'])->assertUnprocessable()->assertJsonValidationErrors('website');

        // One number: six unfinished orders in a day, and delivered ones do not count.
        foreach (range(1, 5) as $i) {
            OnlineOrder::query()->update(['status' => 'rejected']);
            $this->place()->assertCreated();
        }
        OnlineOrder::query()->update(['status' => 'rejected']);
        $this->place()->assertUnprocessable()->assertJsonValidationErrors('customer_phone');
        OnlineOrder::query()->update(['status' => 'completed']);
        $this->place()->assertCreated();

        // One internet address: 40 a day. Sending the same order again still answers.
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (range(8, 40) as $i) {
            $this->place($last = ['uuid' => (string) Str::uuid(), 'customer_phone' => '03'.str_pad((string) $i, 9, '0', STR_PAD_LEFT)])->assertCreated();
        }
        $this->place(['customer_phone' => '03111111111'])->assertUnprocessable()->assertJsonValidationErrors('shop');
        $this->place($last)->assertOk();
    }

    public function test_customers_see_times_only_when_they_are_set(): void
    {
        $this->getJson('/api/v1/shop')->assertJsonPath('shop.delivery_minutes', null);
        Setting::write(['delivery_minutes' => 45, 'pickup_minutes' => 20]);
        $this->getJson('/api/v1/shop')->assertJsonPath('shop.delivery_minutes', 45)->assertJsonPath('shop.pickup_minutes', 20);
    }
}
