<?php

namespace Tests\Feature;

use App\Models\AbandonedCheckout;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppMessengerManualOrderCapiTest extends TestCase
{
    use RefreshDatabase;

    private function configureMeta(): void
    {
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1769412337419122']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'EAATESTTOKEN_CHAT_PURCHASE']);
        Setting::updateOrCreate(['key' => 'site_name'], ['value' => 'Nawarika']);
        Setting::updateOrCreate(['key' => 'global_delivery_charge'], ['value' => '70']);
        Cache::forget('site_settings');
        Cache::forget('meta_capi_recent_events');
    }

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_render_create_whatsapp_messenger_order_page(): void
    {
        $this->configureMeta();
        $admin = $this->createAdmin();

        $res = $this->actingAs($admin)->get(route('admin.orders.create'));
        $res->assertOk();
        $res->assertSee('Add WhatsApp / Messenger Purchase');
        $res->assertSee('Smart Paste from Chat');
        $res->assertSee('Meta CAPI Purchase');
        $res->assertSee('LIVE READY');
        $res->assertSee('name="order_source"', false);
        $res->assertSee('name="send_capi_purchase"', false);
    }

    public function test_whatsapp_order_creation_decrements_stock_and_sends_rich_chat_capi_purchase(): void
    {
        $this->configureMeta();
        $admin = $this->createAdmin();

        $captured = [];
        Http::fake([
            'https://graph.facebook.com/*' => function ($request) use (&$captured) {
                $captured[] = $request->data();
                return Http::response(['events_received' => 1, 'fbtrace_id' => 'WA_TRACE_01'], 200);
            },
        ]);

        $cat = Category::firstOrCreate(['slug' => '15ml-wa'], ['name' => '15ml', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Dior Sauvage 15ml',
            'slug' => 'dior-sauvage-15ml-wa-test',
            'price' => 349,
            'stock' => 10,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.orders.store'), [
            'order_source' => 'whatsapp',
            'name' => 'Rakib Hasan',
            'phone' => '০১৭১১-২২৩৩৪৪',
            'email' => 'rakib@example.com',
            'address' => 'মিরপুর ১০, ঢাকা ১২১৬',
            'status' => 'confirm',
            'shipping' => 0,
            'notes' => 'Ordered via WhatsApp chat',
            'capi_action_source' => 'chat',
            'send_capi_purchase' => '1',
            'decrement_stock' => '1',
            'run_fraud_check' => '0',
            'items' => [
                [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'price' => 349,
                    'quantity' => 2,
                ],
                [
                    'product_id' => null,
                    'product_name' => 'Custom 6ml 8-Piece Combo',
                    'price' => 999,
                    'quantity' => 1,
                ],
            ],
        ]);

        $order = Order::with('items')->latest('id')->firstOrFail();
        $response->assertRedirect(route('admin.orders.show', $order));
        $response->assertSessionHas('success');

        $this->assertSame('whatsapp', $order->order_source);
        $this->assertSame('chat', $order->capi_action_source);
        $this->assertSame('01711-223344', $order->phone);
        $this->assertSame('Dhaka', $order->city);
        $this->assertSame('Dhaka', $order->state);
        $this->assertSame('1216', $order->zip);
        $this->assertEquals(1697.00, (float) $order->subtotal);
        $this->assertEquals(1697.00, (float) $order->total);
        $this->assertNotNull($order->capi_purchase_sent_at);
        $this->assertSame(8, (int) $product->fresh()->stock);
        $this->assertCount(2, $order->items);

        // Verify Meta CAPI Purchase payload
        $this->assertCount(1, $captured);
        $event = $captured[0]['data'][0];
        $this->assertSame('Purchase', $event['event_name']);
        $this->assertSame('chat', $event['action_source']);
        $this->assertArrayNotHasKey('event_source_url', $event);
        $this->assertSame($order->order_number, $event['event_id']);

        $cd = $event['custom_data'];
        $this->assertEquals(1697.00, (float) $cd['value']);
        $this->assertSame('BDT', $cd['currency']);
        $this->assertSame('whatsapp', $cd['order_channel']);
        $this->assertSame($order->order_number, $cd['order_id']);
        $this->assertSame(3, (int) $cd['num_items']);
        $this->assertCount(2, $cd['contents']);
        $this->assertSame((string) $product->id, $cd['contents'][0]['id']);

        $ud = $event['user_data'];
        $this->assertSame([hash('sha256', '8801711223344')], $ud['ph']);
        $this->assertSame([hash('sha256', 'rakib@example.com')], $ud['em']);
        $this->assertSame([hash('sha256', 'rakib')], $ud['fn']);
        $this->assertSame([hash('sha256', 'hasan')], $ud['ln']);
        $this->assertSame([hash('sha256', 'dhaka')], $ud['ct']);
        $this->assertSame([hash('sha256', 'dhaka')], $ud['st']);
        $this->assertSame([hash('sha256', '1216')], $ud['zp']);
        $this->assertSame([hash('sha256', 'bd')], $ud['country']);
        $this->assertSame([hash('sha256', 'cust_8801711223344')], $ud['external_id']);

        // Order show page renders WhatsApp badge & CAPI action source
        $showRes = $this->actingAs($admin)->get(route('admin.orders.show', $order));
        $showRes->assertOk();
        $showRes->assertSee('WhatsApp');
        $showRes->assertSee('chat');
        $showRes->assertSee('Resend');
    }

    public function test_messenger_order_inherits_prior_browser_attribution_and_recovers_abandoned_checkout(): void
    {
        $this->configureMeta();
        $admin = $this->createAdmin();

        $captured = [];
        Http::fake([
            'https://graph.facebook.com/*' => function ($request) use (&$captured) {
                $captured[] = $request->data();
                return Http::response(['events_received' => 1], 200);
            },
        ]);

        // Prior website order from same customer phone with Meta click/browser signals
        Order::create([
            'order_number' => 'ORD-PRIOR-99',
            'name' => 'Nadia Islam',
            'email' => 'nadia@example.com',
            'phone' => '01819001122',
            'address' => 'Banani, Dhaka',
            'city' => 'Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'delivered',
            'payment_method' => 'cod',
            'order_source' => 'website',
            'ip_address' => '103.112.50.10',
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)',
            'fbp' => 'fb.1.1700000000.1234567890',
            'fbc' => 'fb.1.1700000000.IwAR_PRIOR_CLICK',
            'external_id' => 'ext_prior_nadia_01',
        ]);

        $abandoned = AbandonedCheckout::create([
            'session_id' => 'sess_nadia_1',
            'ip_address' => '103.112.50.10',
            'name' => 'Nadia Islam',
            'phone' => '01819001122',
            'address' => 'Banani, Dhaka',
            'cart_items' => [['name' => 'Miss Dior 15ml', 'quantity' => 1]],
            'cart_total' => 899,
            'item_count' => 1,
            'status' => 'open',
            'last_activity_at' => now()->subMinutes(15),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.store'), [
            'order_source' => 'messenger',
            'name' => 'Nadia Islam',
            'phone' => '+8801819001122',
            'address' => 'Road 11, Banani, Dhaka',
            'status' => 'confirm',
            'shipping' => 0,
            'capi_action_source' => 'chat',
            'send_capi_purchase' => '1',
            'run_fraud_check' => '0',
            'items' => [
                [
                    'product_id' => null,
                    'product_name' => 'Women 15ml 4-Piece Combo',
                    'price' => 899,
                    'quantity' => 1,
                ],
            ],
        ])->assertRedirect();

        $msgOrder = Order::where('order_source', 'messenger')->firstOrFail();
        $this->assertSame('fb.1.1700000000.1234567890', $msgOrder->fbp);
        $this->assertSame('fb.1.1700000000.IwAR_PRIOR_CLICK', $msgOrder->fbc);
        $this->assertSame('ext_prior_nadia_01', $msgOrder->external_id);
        $this->assertSame('103.112.50.10', $msgOrder->ip_address);

        $abandoned->refresh();
        $this->assertSame('recovered', $abandoned->status);
        $this->assertSame($msgOrder->id, $abandoned->recovered_order_id);

        $this->assertCount(1, $captured);
        $event = $captured[0]['data'][0];
        $this->assertSame('chat', $event['action_source']);
        $this->assertSame('messenger', $event['custom_data']['order_channel']);
        $this->assertSame('fb.1.1700000000.1234567890', $event['user_data']['fbp']);
        $this->assertSame('fb.1.1700000000.IwAR_PRIOR_CLICK', $event['user_data']['fbc']);
        $this->assertSame('103.112.50.10', $event['user_data']['client_ip_address']);
        $this->assertSame([hash('sha256', 'nadia@example.com')], $event['user_data']['em']);
    }

    public function test_manual_order_can_skip_immediate_capi_filter_by_channel_and_send_later(): void
    {
        $this->configureMeta();
        $admin = $this->createAdmin();

        $captured = [];
        Http::fake([
            'https://graph.facebook.com/*' => function ($request) use (&$captured) {
                $captured[] = $request->data();
                return Http::response(['events_received' => 1], 200);
            },
        ]);

        // Create WhatsApp order WITHOUT immediate CAPI
        $this->actingAs($admin)->post(route('admin.orders.store'), [
            'order_source' => 'whatsapp',
            'name' => 'Farhan Kabir',
            'phone' => '01911223344',
            'address' => 'Agrabad, Chattogram',
            'status' => 'pending',
            'shipping' => 70,
            'send_capi_purchase' => '0',
            'run_fraud_check' => '0',
            'items' => [
                [
                    'product_id' => null,
                    'product_name' => 'Bleu de Chanel 30ml',
                    'price' => 499,
                    'quantity' => 1,
                ],
            ],
        ])->assertRedirect();

        $order = Order::where('phone', '01911223344')->firstOrFail();
        $this->assertNull($order->capi_purchase_sent_at);
        $this->assertCount(0, $captured);

        // Orders index channel filtering works
        $waList = $this->actingAs($admin)->get(route('admin.orders.index', ['source' => 'whatsapp']));
        $waList->assertOk();
        $waList->assertSee($order->order_number);
        $waList->assertSee('WhatsApp');

        $msgList = $this->actingAs($admin)->get(route('admin.orders.index', ['source' => 'messenger']));
        $msgList->assertOk();
        $msgList->assertDontSee($order->order_number);

        // Sending CAPI Purchase later works via the button and sends action_source=chat
        $this->actingAs($admin)->post(route('admin.orders.send-capi-purchase', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($order->fresh()->capi_purchase_sent_at);
        $this->assertCount(1, $captured);
        $this->assertSame('chat', $captured[0]['data'][0]['action_source']);
        $this->assertEquals(569.00, (float) $captured[0]['data'][0]['custom_data']['value']);
    }
}
