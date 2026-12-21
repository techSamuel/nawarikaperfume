<?php

namespace Tests\Feature;

use App\Jobs\SendFacebookCapiEvent;
use App\Models\Category;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaPurchaseMaxEmqAndSteadfastSyncTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function createProduct(string $name = 'Dior Sauvage 30ml', float $price = 499): Product
    {
        $cat = Category::firstOrCreate(['slug' => '30ml-perfume'], ['name' => '30ml Perfume', 'is_active' => true]);
        return Product::create([
            'category_id' => $cat->id,
            'name' => $name,
            'slug' => 'prod-' . uniqid(),
            'price' => $price,
            'stock' => 25,
            'is_active' => true,
        ]);
    }

    private function configureMeta(string $triggerMode = 'smart_checkout'): void
    {
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1769412337419122']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'EAATESTTOKEN_MAX']);
        Setting::updateOrCreate(['key' => 'meta_purchase_trigger_mode'], ['value' => $triggerMode]);
        Setting::updateOrCreate(['key' => 'fraud_check_auto_on_order'], ['value' => '0']);
        Cache::forget('site_settings');
        Cache::forget('meta_capi_recent_events');
    }

    private function configureSteadfast(): void
    {
        Setting::updateOrCreate(['key' => 'steadfast_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'steadfast_base_url'], ['value' => 'https://portal.packzy.com/api/v1']);
        Setting::updateOrCreate(['key' => 'steadfast_api_key'], ['value' => 'sf_live_key']);
        Setting::updateOrCreate(['key' => 'steadfast_secret_key'], ['value' => 'sf_live_secret']);
        Setting::updateOrCreate(['key' => 'steadfast_webhook_token'], ['value' => 'sf_token_999']);
        Cache::forget('site_settings');
    }

    public function test_bangla_phone_and_bangla_address_produce_full_purchase_emq_and_confirmation_advanced_matching(): void
    {
        $this->configureMeta('smart_checkout');
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        // Verify Bangla + 00880 phone hashing & Bangla city/neighborhood extraction directly
        $this->assertSame(hash('sha256', '8801712345678'), SendFacebookCapiEvent::hashPhone('০১৭১২-৩৪৫৬৭৮'));
        $this->assertSame(hash('sha256', '8801712345678'), SendFacebookCapiEvent::hashPhone('008801712345678'));
        $this->assertSame('dhaka', SendFacebookCapiEvent::extractCityFromAddress('বাসা ১২, রোড ৪, মিরপুর ১০'));
        $this->assertSame('chattogram', SendFacebookCapiEvent::extractCityFromAddress('আগ্রাবাদ, চট্টগ্রাম'));
        $this->assertSame('1216', SendFacebookCapiEvent::extractZipFromAddress('মিরপুর, ঢাকা-১২১৬'));

        $product = $this->createProduct('Hawas Fire 30ml', 499);
        $this->post(route('cart.add', $product->id), ['quantity' => 1]);

        $res = $this->withHeaders([
            'CF-Connecting-IP' => '103.88.77.66',
            'User-Agent' => 'Mozilla/5.0 BanglaBuyer',
        ])->post(route('checkout.store'), [
            'name' => 'Tanvir Rahman',
            'phone' => '০১৮১১-২২৩৩৪৪',
            'address' => 'বাসা ৫, মিরপুর ১০, ঢাকা-১২১৬',
            'fbclid' => 'IwAR_PURCHASE_AD_CLICK',
        ]);

        $res->assertRedirect();
        $order = Order::latest('id')->firstOrFail();

        $this->assertSame('dhaka', $order->city);
        $this->assertSame('dhaka', $order->state);
        $this->assertSame('1216', $order->zip);
        $this->assertNotNull($order->capi_purchase_sent_at);

        Http::assertSent(function ($req) use ($order, $product) {
            if (!str_contains($req->url(), 'graph.facebook.com/v21.0/1769412337419122/events')) {
                return false;
            }
            $event = $req->data()['data'][0] ?? [];
            $ud = $event['user_data'] ?? [];
            $cd = $event['custom_data'] ?? [];

            return ($event['event_name'] ?? null) === 'Purchase'
                && ($event['event_id'] ?? null) === $order->order_number
                && ($cd['delivery_category'] ?? null) === 'home_delivery'
                && ($cd['content_name'] ?? null) === 'Hawas Fire 30ml'
                && ($cd['content_category'] ?? null) === '30ml Perfume'
                && ($cd['content_ids'][0] ?? null) === (string) $product->id
                && ($ud['ph'][0] ?? null) === hash('sha256', '8801811223344')
                && ($ud['fn'][0] ?? null) === hash('sha256', 'tanvir')
                && ($ud['ln'][0] ?? null) === hash('sha256', 'rahman')
                && ($ud['ct'][0] ?? null) === hash('sha256', 'dhaka')
                && ($ud['st'][0] ?? null) === hash('sha256', 'dhaka')
                && ($ud['zp'][0] ?? null) === hash('sha256', '1216')
                && !empty($ud['fbp'])
                && str_contains((string) ($ud['fbc'] ?? ''), 'IwAR_PURCHASE_AD_CLICK')
                && ($ud['client_ip_address'] ?? null) === '103.88.77.66';
        });

        // Confirmation page re-initializes Pixel with order customer hashes & fires Purchase with delivery_category
        $conf = $this->get(route('order.confirmation', $order->order_number));
        $conf->assertOk()
            ->assertSee("fbq('init', '1769412337419122', window.__metaMatchData);", false)
            ->assertSee(hash('sha256', '8801811223344'), false)
            ->assertSee("delivery_category: 'home_delivery'", false)
            ->assertSee("fbq('track', 'Purchase', payload", false);

        // Telemetry recorded in cache for Admin Tracking & API analytics
        $telemetry = Cache::get('meta_capi_recent_events', []);
        $this->assertNotEmpty($telemetry);
        $purchaseLog = collect($telemetry)->firstWhere('event_name', 'Purchase');
        $this->assertNotNull($purchaseLog);
        $this->assertTrue($purchaseLog['ok']);
        $this->assertGreaterThanOrEqual(9, $purchaseLog['signal_count']);
    }

    public function test_failed_purchase_capi_is_not_falsely_marked_sent_and_can_be_retried_from_admin(): void
    {
        $this->configureMeta('all_checkout');
        $failPurchase = true;
        Http::fake(function ($req) use (&$failPurchase) {
            if (str_contains($req->url(), 'graph.facebook.com')) {
                $evName = $req->data()['data'][0]['event_name'] ?? '';
                if ($evName === 'Purchase' && $failPurchase) {
                    return Http::response(['error' => ['message' => 'Invalid token']], 400);
                }
                return Http::response(['events_received' => 1], 200);
            }
            return Http::response([], 200);
        });

        $product = $this->createProduct('Creed Aventus 15ml', 349);
        $this->post(route('cart.add', $product->id), ['quantity' => 1]);
        $this->post(route('checkout.store'), [
            'name' => 'Retry Customer',
            'phone' => '01755001122',
            'address' => 'Banani, Dhaka',
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        // Crucial: must stay NULL when Meta rejected the event!
        $this->assertNull($order->capi_purchase_sent_at);

        // Admin manually retries once token is fixed
        $failPurchase = false;
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('admin.orders.send-capi-purchase', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($order->fresh()->capi_purchase_sent_at);
    }

    public function test_add_payment_info_fires_once_per_checkout_session_and_custom_combo_fires_view_content(): void
    {
        $this->configureMeta('smart_checkout');
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $product = $this->createProduct('Bleu de Chanel 15ml', 349);
        $this->postJson(route('cart.add', $product->id), ['quantity' => 1])->assertOk();

        // First complete phone + address entry fires AddPaymentInfo
        $first = $this->postJson(route('api.meta.match'), [
            'name' => 'Nabil Hasan',
            'phone' => '০১৭২২৩৩৪৪৫৫',
            'address' => 'উত্তরা সেক্টর ৭, ঢাকা',
        ]);
        $first->assertOk();
        $eventId = $first->json('add_payment_info.event_id');
        $this->assertNotEmpty($eventId);

        Http::assertSent(function ($req) use ($eventId) {
            $ev = $req->data()['data'][0] ?? [];
            return ($ev['event_name'] ?? null) === 'AddPaymentInfo'
                && ($ev['event_id'] ?? null) === $eventId
                && ($ev['user_data']['ph'][0] ?? null) === hash('sha256', '8801722334455')
                && ($ev['user_data']['ct'][0] ?? null) === hash('sha256', 'dhaka');
        });

        // Second identical call does NOT duplicate AddPaymentInfo
        $second = $this->postJson(route('api.meta.match'), [
            'name' => 'Nabil Hasan',
            'phone' => '০১৭২২৩৩৪৪৫৫',
            'address' => 'উত্তরা সেক্টর ৭, ঢাকা',
        ]);
        $second->assertOk();
        $this->assertNull($second->json('add_payment_info'));

        // Direct chat order tracking fires Contact CAPI
        $this->postJson(route('api.meta.chat-order'), [
            'channel' => 'whatsapp',
            'event_id' => 'chat_wa_test_1',
            'product_id' => (string) $product->id,
            'product_name' => $product->name,
            'value' => 349,
            'quantity' => 1,
        ])->assertOk();

        Http::assertSent(fn($req) => ($req->data()['data'][0]['event_name'] ?? null) === 'Contact'
            && ($req->data()['data'][0]['event_id'] ?? null) === 'chat_wa_test_1');

        // Custom Combo page fires ViewContent CAPI + Pixel
        $pack = ComboPack::create(['name' => '4 Pcs 15ml', 'bottle_size' => '15ml', 'item_count' => 4, 'price' => 899, 'is_active' => true]);
        ComboPerfume::create(['name' => 'Dior Sauvage', 'gender' => 'male', 'is_active' => true]);

        $comboRes = $this->get(route('custom-combo.index'));
        $comboRes->assertOk()->assertSee("fbq('track', 'ViewContent'", false);

        Http::assertSent(fn($req) => ($req->data()['data'][0]['event_name'] ?? null) === 'ViewContent'
            && in_array('combo_' . $pack->id, $req->data()['data'][0]['custom_data']['content_ids'] ?? [], true));
    }

    public function test_admin_direct_transition_to_delivered_fires_purchase_capi_and_tracking_analytics_renders(): void
    {
        $this->configureMeta('confirm_only');
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $admin = $this->createAdmin();
        $product = $this->createProduct('Vampire Blood 30ml', 499);
        $order = Order::create([
            'order_number' => 'ORD-DIRECT-DEL',
            'name' => 'Sakib Mia',
            'phone' => '01912345678',
            'address' => 'Sylhet Sadar',
            'city' => 'sylhet',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
            'fbp' => 'fb.1.1700000000000.1234567890',
            'fbc' => 'fb.1.1700000000000.IwAR_DIRECT',
            'external_id' => 'v_direct_test_1',
            'ip_address' => '103.10.10.10',
            'user_agent' => 'Mozilla/5.0',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 1,
        ]);

        // Jumping directly from pending -> delivered (skipping confirm) MUST still fire Purchase CAPI!
        $this->actingAs($admin)
            ->patch(route('admin.orders.update-status', $order), ['status' => 'delivered'])
            ->assertRedirect();

        $this->assertNotNull($order->fresh()->capi_purchase_sent_at);
        Http::assertSent(fn($req) => ($req->data()['data'][0]['event_name'] ?? null) === 'Purchase'
            && ($req->data()['data'][0]['event_id'] ?? null) === 'ORD-DIRECT-DEL');

        // Admin Settings -> Tracking & API tab shows EMQ coverage & confirm_only warning
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'tracking']))
            ->assertOk()
            ->assertSee('Meta Purchase EMQ')
            ->assertSee('Running Purchase-Only Ads?')
            ->assertSee('Live Recent CAPI Events');
    }

    public function test_steadfast_tracking_update_webhook_stale_auto_sync_and_bulk_sync_resolve_in_review(): void
    {
        $this->configureSteadfast();
        $this->configureMeta('confirm_only');
        $admin = $this->createAdmin();
        $product = $this->createProduct('Azzaro Wanted 30ml', 499);

        // 1. Order stuck on in_review receives Steadfast tracking_update webhook (no status field, only tracking_message)
        $order1 = Order::create([
            'order_number' => 'ORD-SF-TRK1',
            'name' => 'Transit Buyer',
            'phone' => '01711002233',
            'address' => 'Dhanmondi, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'confirm',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '888111',
            'courier_status' => 'in_review',
            'courier_status_updated_at' => now(),
        ]);

        $this->withHeaders(['Authorization' => 'Bearer sf_token_999'])
            ->postJson(route('webhooks.steadfast'), [
                'notification_type' => 'tracking_update',
                'consignment_id' => 888111,
                'invoice' => 'ORD-SF-TRK1',
                'tracking_message' => 'Parcel picked up and on the way to destination hub',
            ])->assertOk();

        $order1->refresh();
        $this->assertSame('in_transit', $order1->courier_status);
        $this->assertSame('shipped', $order1->status);
        $this->assertSame('Parcel picked up and on the way to destination hub', $order1->courier_response['latest_tracking_message']);

        // Courier settings tab displays live webhook diagnostic status
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'courier']))
            ->assertOk()
            ->assertSee('Connected (HTTP 200)')
            ->assertSee('ORD-SF-TRK1');

        // 2. Stale in_review order auto-syncs live status + tracking timeline when admin opens order detail page
        $order2 = Order::create([
            'order_number' => 'ORD-SF-STALE',
            'name' => 'Stale Buyer',
            'phone' => '01722003344',
            'address' => 'Uttara, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '888222',
            'courier_status' => 'in_review',
            'courier_status_updated_at' => now()->subMinutes(15),
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/status_by_cid/888111' => Http::response(['status' => 200, 'delivery_status' => 'pending'], 200),
            'https://portal.packzy.com/api/v1/status_by_cid/888222' => Http::response(['status' => 200, 'delivery_status' => 'pending'], 200),
            'https://portal.packzy.com/api/v1/status_by_cid/888333' => Http::response(['status' => 200, 'delivery_status' => 'delivered'], 200),
            'https://portal.packzy.com/api/v1/trackings_by_invoice/ORD-SF-STALE' => Http::response([
                'status' => 200,
                'data' => [
                    ['tracking_message' => 'Assigned to delivery rider in Uttara Hub', 'created_at' => '2026-12-21 15:00:00'],
                ],
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order2))
            ->assertOk()
            ->assertSee('With Courier / On The Way')
            ->assertSee('Assigned to delivery rider in Uttara Hub');

        $this->assertSame('pending', $order2->fresh()->courier_status);

        // 3. Bulk Sync Active Couriers updates delivered order & fires Purchase CAPI
        $order3 = Order::create([
            'order_number' => 'ORD-SF-BULK',
            'name' => 'Bulk Sync Buyer',
            'phone' => '01833004455',
            'address' => 'Chattogram',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '888333',
            'courier_status' => 'in_review',
            'courier_status_updated_at' => now()->subHours(2),
        ]);
        $order3->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.sync-all-courier'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order3->refresh();
        $this->assertSame('delivered', $order3->courier_status);
        $this->assertSame('delivered', $order3->status);
        $this->assertNotNull($order3->capi_purchase_sent_at);

        Http::assertSent(fn($req) => str_contains($req->url(), 'graph.facebook.com')
            && ($req->data()['data'][0]['event_name'] ?? null) === 'Purchase'
            && ($req->data()['data'][0]['event_id'] ?? null) === 'ORD-SF-BULK');
    }

    public function test_steadfast_tracking_and_merchant_urls_avoid_broken_short_t_links(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();

        // Short API tracking code (Steadfast v2 rejects /t/{short} and /tl/{short} with 404)
        $shortOrder = Order::create([
            'order_number' => 'ORD-SF-URL1',
            'name' => 'Short Code Buyer',
            'phone' => '01744001122',
            'address' => 'Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '991122',
            'courier_tracking_code' => '15BA4A649',
            'courier_status' => 'pending',
            'courier_status_updated_at' => now(),
        ]);

        $this->assertNull($shortOrder->courier_tracking_url);
        $this->assertSame('https://steadfast.com.bd/user/consignment/991122', $shortOrder->courier_merchant_url);

        // Admin order views link Consignment ID to Steadfast Merchant Portal and never render broken /t/ link
        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('https://steadfast.com.bd/user/consignment/991122', false)
            ->assertDontSee('steadfast.com.bd/t/15BA4A649', false);

        $this->actingAs($admin)->get(route('admin.orders.show', $shortOrder))
            ->assertOk()
            ->assertSee('https://steadfast.com.bd/user/consignment/991122', false)
            ->assertDontSee('steadfast.com.bd/t/15BA4A649', false);

        // Long Steadfast v2 public token (20-64 chars) resolves to /tl/{token}
        $tokenOrder = Order::create([
            'order_number' => 'ORD-SF-URL2',
            'name' => 'Token Buyer',
            'phone' => '01744001133',
            'address' => 'Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '991123',
            'courier_tracking_code' => 'SFR261221STABCD123456BD',
            'courier_status' => 'pending',
            'courier_status_updated_at' => now(),
        ]);
        $this->assertSame('https://steadfast.com.bd/tl/SFR261221STABCD123456BD', $tokenOrder->courier_tracking_url);

        // Explicit tracking_link in courier_response is used directly
        $explicitOrder = Order::create([
            'order_number' => 'ORD-SF-URL3',
            'name' => 'Explicit Link Buyer',
            'phone' => '01744001144',
            'address' => 'Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '991124',
            'courier_tracking_code' => '15BA4A650',
            'courier_response' => ['tracking_link' => 'https://steadfast.com.bd/tl/customSignedToken1234567890'],
            'courier_status' => 'pending',
            'courier_status_updated_at' => now(),
        ]);
        $this->assertSame('https://steadfast.com.bd/tl/customSignedToken1234567890', $explicitOrder->courier_tracking_url);
    }
}
