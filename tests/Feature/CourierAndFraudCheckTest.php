<?php

namespace Tests\Feature;

use App\Mail\AdminNewOrderMail;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CourierAndFraudCheckTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function createProduct(int $stock = 20, float $price = 499): Product
    {
        $cat = Category::firstOrCreate(['slug' => 'courier-test-cat'], ['name' => 'Courier Test', 'is_active' => true]);
        return Product::create([
            'category_id' => $cat->id,
            'name' => 'Test Perfume 30ml',
            'slug' => 'test-perfume-' . uniqid(),
            'price' => $price,
            'stock' => $stock,
            'is_active' => true,
        ]);
    }

    private function configureSteadfast(): void
    {
        Setting::updateOrCreate(['key' => 'steadfast_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'steadfast_base_url'], ['value' => 'https://portal.packzy.com/api/v1']);
        Setting::updateOrCreate(['key' => 'steadfast_api_key'], ['value' => 'sf_test_key']);
        Setting::updateOrCreate(['key' => 'steadfast_secret_key'], ['value' => 'sf_test_secret']);
        Setting::updateOrCreate(['key' => 'steadfast_webhook_token'], ['value' => 'sf_wh_secret_123']);
        Setting::updateOrCreate(['key' => 'fraud_check_auto_on_order'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'admin_order_notification_email'], ['value' => 'admin@example.test']);
        Cache::forget('site_settings');
    }

    private function configurePathao(): void
    {
        Setting::updateOrCreate(['key' => 'pathao_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'pathao_environment'], ['value' => 'sandbox']);
        Setting::updateOrCreate(['key' => 'pathao_client_id'], ['value' => 'pt_client_id']);
        Setting::updateOrCreate(['key' => 'pathao_client_secret'], ['value' => 'pt_client_secret']);
        Setting::updateOrCreate(['key' => 'pathao_username'], ['value' => 'merchant@example.test']);
        Setting::updateOrCreate(['key' => 'pathao_password'], ['value' => 'secretpass']);
        Setting::updateOrCreate(['key' => 'pathao_store_id'], ['value' => '12345']);
        Setting::updateOrCreate(['key' => 'pathao_webhook_secret'], ['value' => 'pt_wh_secret_456']);
        Cache::forget('site_settings');
    }

    public function test_admin_courier_settings_tab_saves_keys_and_tests_connections(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'courier']))
            ->assertStatus(200)
            ->assertSee('Steadfast Courier (Packzy API)')
            ->assertSee('Pathao Courier (Aladdin Merchant API)')
            ->assertSee(route('webhooks.steadfast'), false)
            ->assertSee(route('webhooks.pathao'), false);

        $this->actingAs($admin)->post(route('admin.settings.store'), [
            'current_tab' => 'courier',
            'steadfast_enabled' => '1',
            'steadfast_base_url' => 'https://portal.packzy.com/api/v1',
            'steadfast_api_key' => 'fake_key_abc',
            'steadfast_secret_key' => 'fake_secret_xyz',
            'steadfast_webhook_token' => 'wh_tok',
            'pathao_enabled' => '1',
            'pathao_environment' => 'sandbox',
            'pathao_client_id' => 'cid',
            'pathao_client_secret' => 'csec',
            'pathao_username' => 'u@test.com',
            'pathao_password' => 'pass',
            'pathao_store_id' => '777',
            'fraud_check_auto_on_order' => '1',
        ])->assertRedirect(route('admin.settings.index', ['tab' => 'courier']));

        $this->assertEquals('fake_key_abc', Setting::get('steadfast_api_key'));
        $this->assertEquals('777', Setting::get('pathao_store_id'));

        Http::fake([
            'https://portal.packzy.com/api/v1/ping' => Http::response(['status' => 'ok'], 200),
            'https://portal.packzy.com/api/v1/get_balance' => Http::response(['status' => 200, 'current_balance' => 4520.50], 200),
            'https://courier-api-sandbox.pathao.com/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'tok_123', 'expires_in' => 3600], 200),
            'https://courier-api-sandbox.pathao.com/aladdin/api/v1/stores' => Http::response([
                'data' => ['data' => [['store_id' => 777, 'store_name' => 'Nawarika Main']]],
            ], 200),
        ]);

        $this->actingAs($admin)->postJson(route('admin.settings.test-steadfast'), [
            'steadfast_api_key' => 'fake_key_abc',
            'steadfast_secret_key' => 'fake_secret_xyz',
        ])->assertStatus(200)->assertJson(['success' => true, 'balance' => 4520.50]);

        $this->actingAs($admin)->postJson(route('admin.settings.test-pathao'), [
            'pathao_environment' => 'sandbox',
            'pathao_client_id' => 'cid',
            'pathao_client_secret' => 'csec',
            'pathao_username' => 'u@test.com',
            'pathao_password' => 'pass',
        ])->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_checkout_runs_steadfast_fraud_check_and_sends_high_risk_report_in_admin_email(): void
    {
        $this->configureSteadfast();
        Mail::fake();
        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01711223344' => Http::response([
                'phone' => '01711223344',
                'score' => 33.33,
                'status' => 'Risky',
                'data' => [
                    'total_parcels' => 9,
                    'total_delivered' => 3,
                    'total_cancelled' => 6,
                    'delivered_percentage' => 33.33,
                    'return_percentage' => 66.67,
                    'total_fraud_reports' => ['Fake order reported'],
                ],
            ], 200),
        ]);

        $product = $this->createProduct();
        $this->post(route('cart.add', $product->id), ['quantity' => 1]);
        $this->post(route('checkout.store'), [
            'name' => 'Risky Buyer',
            'phone' => '01711223344',
            'address' => 'Mirpur, Dhaka',
        ])->assertRedirect();

        $order = Order::latest()->firstOrFail();
        $this->assertEquals('high', $order->fraud_risk_level);
        $this->assertEquals(33.33, (float) $order->fraud_risk_score);
        $this->assertEquals(9, $order->fraud_check_data['summary']['total_parcels']);
        $this->assertEquals(1, $order->fraud_check_data['summary']['fraud_reports']);

        Mail::assertSent(AdminNewOrderMail::class, function (AdminNewOrderMail $mail) use ($order) {
            $envelope = $mail->envelope();
            $rendered = $mail->render();
            return $mail->order->id === $order->id
                && str_contains($envelope->subject, 'HIGH RISK')
                && str_contains($rendered, 'HIGH RISK')
                && str_contains($rendered, 'Steadfast');
        });
    }

    public function test_one_click_single_dispatch_to_steadfast_sanitizes_fields(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();
        $product = $this->createProduct();
        $order = Order::create([
            'order_number' => 'ORD-SF-101',
            'name' => 'Jahid {Hasan} $1',
            'phone' => '8801712345678',
            'address' => 'House <12>; Dhanmondi, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 1,
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/create_order' => Http::response([
                'status' => 200,
                'message' => 'Consignment has been created successfully.',
                'consignment' => [
                    'consignment_id' => 998877,
                    'invoice' => 'ORD-SF-101',
                    'tracking_code' => 'TRK-SF-99',
                    'status' => 'in_review',
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.send-courier', $order), [
            'provider' => 'steadfast',
        ])->assertRedirect()->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals('steadfast', $order->courier_provider);
        $this->assertEquals('998877', $order->courier_consignment_id);
        $this->assertEquals('TRK-SF-99', $order->courier_tracking_code);
        $this->assertEquals('in_review', $order->courier_status);
        $this->assertEquals('shipped', $order->status);

        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/create_order')
                && $req['recipient_phone'] === '01712345678'
                && !str_contains($req['recipient_name'], '{')
                && !str_contains($req['recipient_name'], '$')
                && !str_contains($req['recipient_address'], '<')
                && !str_contains($req['recipient_address'], ';');
        });
    }

    public function test_one_click_single_dispatch_to_pathao_authenticates_and_books_order(): void
    {
        $this->configurePathao();
        $admin = $this->createAdmin();
        $product = $this->createProduct();
        $order = Order::create([
            'order_number' => 'ORD-PT-201',
            'name' => 'Tanvir Ahmed',
            'phone' => '01812345678',
            'address' => 'Banani, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'confirm',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 1,
        ]);

        Http::fake([
            'https://courier-api-sandbox.pathao.com/aladdin/api/v1/issue-token' => Http::response([
                'access_token' => 'pathao_tok_abc',
                'expires_in' => 3600,
            ], 200),
            'https://courier-api-sandbox.pathao.com/aladdin/api/v1/orders' => Http::response([
                'code' => 200,
                'data' => [
                    'consignment_id' => 'PT-CON-555',
                    'merchant_order_id' => 'ORD-PT-201',
                    'order_status' => 'Pending',
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.send-courier', $order), [
            'provider' => 'pathao',
        ])->assertRedirect()->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals('pathao', $order->courier_provider);
        $this->assertEquals('PT-CON-555', $order->courier_consignment_id);
        $this->assertEquals('shipped', $order->status);
    }

    public function test_bulk_courier_dispatch_books_selected_and_skips_already_booked(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();

        $o1 = Order::create(['order_number' => 'ORD-BK-1', 'name' => 'A', 'phone' => '01700000001', 'address' => 'Dhaka 1', 'subtotal' => 500, 'shipping' => 70, 'total' => 570, 'status' => 'pending']);
        $o2 = Order::create(['order_number' => 'ORD-BK-2', 'name' => 'B', 'phone' => '01700000002', 'address' => 'Dhaka 2', 'subtotal' => 600, 'shipping' => 70, 'total' => 670, 'status' => 'pending']);
        $o3 = Order::create(['order_number' => 'ORD-BK-3', 'name' => 'C', 'phone' => '01700000003', 'address' => 'Dhaka 3', 'subtotal' => 700, 'shipping' => 70, 'total' => 770, 'status' => 'shipped', 'courier_provider' => 'steadfast', 'courier_consignment_id' => 'ALREADY-1']);

        Http::fake([
            'https://portal.packzy.com/api/v1/create_order/bulk-order' => Http::response([
                'status' => 200,
                'data' => [
                    ['invoice' => 'ORD-BK-1', 'consignment_id' => 1001, 'tracking_code' => 'TRK-1', 'status' => 'success'],
                    ['invoice' => 'ORD-BK-2', 'consignment_id' => 1002, 'tracking_code' => 'TRK-2', 'status' => 'success'],
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.bulk-courier'), [
            'provider' => 'steadfast',
            'order_ids' => [$o1->id, $o2->id, $o3->id],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertEquals('1001', $o1->fresh()->courier_consignment_id);
        $this->assertEquals('1002', $o2->fresh()->courier_consignment_id);
        $this->assertEquals('ALREADY-1', $o3->fresh()->courier_consignment_id);
    }

    public function test_steadfast_webhook_respects_auth_pending_safety_delivered_capi_and_cancel_stock(): void
    {
        $this->configureSteadfast();
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1769412337419122']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'EAATEST']);
        Cache::forget('site_settings');

        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $product = $this->createProduct(10);
        $order = Order::create([
            'order_number' => 'ORD-WH-1',
            'name' => 'Webhook Customer',
            'phone' => '01911223344',
            'address' => 'Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '555666',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 2,
        ]);

        // Bad Bearer token rejected
        $this->postJson(route('webhooks.steadfast'), ['consignment_id' => 555666, 'status' => 'delivered'])
            ->assertStatus(401);

        // Approval pending MUST NOT settle order as delivered
        $this->withHeaders(['Authorization' => 'Bearer sf_wh_secret_123'])
            ->postJson(route('webhooks.steadfast'), [
                'consignment_id' => 555666,
                'invoice' => 'ORD-WH-1',
                'status' => 'delivered_approval_pending',
            ])->assertStatus(200);

        $order->refresh();
        $this->assertEquals('delivered_approval_pending', $order->courier_status);
        $this->assertEquals('shipped', $order->status);
        $this->assertNull($order->capi_purchase_sent_at);

        // Confirmed delivered settles order & sends Purchase CAPI
        $this->withHeaders(['Authorization' => 'Bearer sf_wh_secret_123'])
            ->postJson(route('webhooks.steadfast'), [
                'consignment_id' => 555666,
                'invoice' => 'ORD-WH-1',
                'status' => 'delivered',
            ])->assertStatus(200);

        $order->refresh();
        $this->assertEquals('delivered', $order->status);
        $this->assertNotNull($order->capi_purchase_sent_at);

        Http::assertSent(fn ($req) => ($req->data()['data'][0]['event_name'] ?? null) === 'Purchase');

        // Cancelled webhook on another order restores stock & sends CancelOrder CAPI
        $order2 = Order::create([
            'order_number' => 'ORD-WH-2',
            'name' => 'Cancel Customer',
            'phone' => '01955667788',
            'address' => 'Sylhet',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => '777888',
        ]);
        $order2->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 3,
        ]);

        $this->withHeaders(['Authorization' => 'Bearer sf_wh_secret_123'])
            ->postJson(route('webhooks.steadfast'), [
                'consignment_id' => 777888,
                'invoice' => 'ORD-WH-2',
                'status' => 'cancelled',
            ])->assertStatus(200);

        $this->assertEquals('cancelled', $order2->fresh()->status);
        $this->assertEquals(13, $product->fresh()->stock);
        Http::assertSent(fn ($req) => ($req->data()['data'][0]['event_name'] ?? null) === 'CancelOrder');
    }

    public function test_pathao_webhook_verifies_signature_handles_handshake_and_updates_status(): void
    {
        $this->configurePathao();
        $order = Order::create([
            'order_number' => 'ORD-PTWH-1',
            'name' => 'Pathao Customer',
            'phone' => '01722334455',
            'address' => 'Gulshan, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'pathao',
            'courier_consignment_id' => 'PT-999',
        ]);

        // Bad signature rejected
        $this->postJson(route('webhooks.pathao'), ['event' => 'webhook_integration'])
            ->assertStatus(401);

        // Valid handshake returns 202 + secret header
        $this->withHeaders(['X-PATHAO-Signature' => 'pt_wh_secret_456'])
            ->postJson(route('webhooks.pathao'), ['event' => 'webhook_integration'])
            ->assertStatus(202)
            ->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'pt_wh_secret_456');

        // Delivered webhook updates order status
        $this->withHeaders(['X-PATHAO-Signature' => 'pt_wh_secret_456'])
            ->postJson(route('webhooks.pathao'), [
                'consignment_id' => 'PT-999',
                'merchant_order_id' => 'ORD-PTWH-1',
                'order_status' => 'Delivered',
                'order_status_slug' => 'delivered',
            ])
            ->assertStatus(202)
            ->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'pt_wh_secret_456');

        $order->refresh();
        $this->assertEquals('delivered', $order->status);
        $this->assertEquals('Delivered', $order->courier_status);
    }

    public function test_manual_fraud_check_parses_real_packzy_volume_band_and_fraud_categories(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();

        $order = Order::create([
            'order_number' => 'ORD-PKZ-1',
            'name' => 'Repeat Risky',
            'phone' => '০১৭১২৩৪৫৬৭৮',
            'address' => 'Mirpur, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01712345678' => Http::response([
                'status' => 200,
                'phone' => '01712345678',
                'score' => null,
                'level' => null,
                'reasons' => [],
                'scoring_disabled' => true,
                'doubtful_reports' => false,
                'total_reports' => 26,
                'delivery_ratio' => 25,
                'cancellation_ratio' => 75,
                'volume_band' => 'high',
                'volume_range' => '50+',
                'delivered_count' => null,
                'cancelled_count' => null,
                'fraud_categories' => [
                    'fake_order' => 8,
                    'no_response' => 5,
                    'blocked' => 4,
                    'cancelled_after_confirm' => 4,
                    'other' => 2,
                ],
                'return_ratio' => 75,
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals('high', $order->fraud_risk_level);
        $this->assertEquals(25.0, (float) $order->fraud_risk_score);
        $this->assertEquals(26, $order->fraud_check_data['summary']['fraud_reports']);
        $this->assertEquals('50+', $order->fraud_check_data['summary']['volume_range']);
        $this->assertEquals('high', $order->fraud_check_data['summary']['volume_band']);
        $this->assertFalse($order->fraud_check_data['couriers']['steadfast']['has_exact_counts']);
        $this->assertEquals(8, $order->fraud_check_data['summary']['fraud_categories']['fake_order']);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertStatus(200)
            ->assertSee('HIGH RISK')
            ->assertSee('25.0%')
            ->assertSee('75.0%')
            ->assertSee('50+ (High)')
            ->assertSee('Fake Order: 8')
            ->assertSee('No Response: 5');

        $mail = new AdminNewOrderMail($order);
        $rendered = $mail->render();
        $this->assertStringContainsString('HIGH RISK', $rendered);
        $this->assertStringContainsString('25.0%', $rendered);
        $this->assertStringContainsString('50+ (High)', $rendered);
        $this->assertStringContainsString('Fake Order: 8', $rendered);
    }

    public function test_packzy_high_delivery_ratio_without_counts_classifies_as_low_risk(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();

        $order = Order::create([
            'order_number' => 'ORD-PKZ-LOW',
            'name' => 'Good Buyer',
            'phone' => '01811223344',
            'address' => 'Banani, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01811223344' => Http::response([
                'status' => 200,
                'phone' => '01811223344',
                'score' => null,
                'level' => null,
                'scoring_disabled' => true,
                'doubtful_reports' => false,
                'total_reports' => 0,
                'delivery_ratio' => 92,
                'cancellation_ratio' => 8,
                'volume_band' => 'medium',
                'volume_range' => '10-24',
                'delivered_count' => null,
                'cancelled_count' => null,
                'fraud_categories' => [],
                'return_ratio' => 8,
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals('low', $order->fraud_risk_level);
        $this->assertEquals(92.0, (float) $order->fraud_risk_score);
        $this->assertEquals('LOW RISK (SAFE)', $order->fraud_check_data['risk_label']);
    }

    public function test_packzy_new_customer_with_null_ratios_classifies_as_new_and_shows_na_in_email(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();

        $order = Order::create([
            'order_number' => 'ORD-PKZ-NEW',
            'name' => 'Brand New Buyer',
            'phone' => '01900000001',
            'address' => 'Uttara, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01900000001' => Http::response([
                'status' => 200,
                'phone' => '01900000001',
                'score' => null,
                'level' => null,
                'scoring_disabled' => true,
                'doubtful_reports' => false,
                'total_reports' => 0,
                'delivery_ratio' => null,
                'cancellation_ratio' => null,
                'volume_band' => 'none',
                'volume_range' => null,
                'delivered_count' => null,
                'cancelled_count' => null,
                'fraud_categories' => [],
                'return_ratio' => null,
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals('new', $order->fraud_risk_level);
        $this->assertNull($order->fraud_risk_score);

        $rendered = (new AdminNewOrderMail($order))->render();
        $this->assertStringContainsString('N/A', $rendered);
        $this->assertStringNotContainsString('>0%<', $rendered);
    }

    public function test_manual_fraud_check_surfaces_steadfast_api_error_in_flash_and_order_view(): void
    {
        $this->configureSteadfast();
        $admin = $this->createAdmin();

        $order = Order::create([
            'order_number' => 'ORD-PKZ-ERR',
            'name' => 'Error Test Buyer',
            'phone' => '01755667788',
            'address' => 'Dhanmondi, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01755667788' => Http::response([
                'message' => 'Unauthorized',
            ], 401),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, '401'))
            ->assertSessionMissing('success');

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertStatus(200)
            ->assertSee('Invalid Steadfast API Key or Secret Key (401).');
    }

    public function test_redx_settings_save_custom_base_url_and_test_connection(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'courier']))
            ->assertStatus(200)
            ->assertSee('RedX Courier (OpenAPI & Risk Check)', false)
            ->assertSee('https://openapi.redx.com.bd/v1.0.0-beta')
            ->assertSee('pathao_base_url')
            ->assertSee('redx_base_url')
            ->assertSee('redx_fraud_base_url');

        $this->actingAs($admin)->post(route('admin.settings.store'), [
            'current_tab' => 'courier',
            'pathao_base_url' => 'https://custom-pathao.example.test',
            'redx_enabled' => '1',
            'redx_environment' => 'production',
            'redx_base_url' => 'https://custom-redx.example.test/v1.0.0-beta',
            'redx_api_token' => 'rx_jwt_test_token',
            'redx_fraud_base_url' => 'https://custom-redx-fraud.example.test',
            'redx_phone' => '01700000099',
            'redx_password' => 'rx_pass',
        ])->assertRedirect(route('admin.settings.index', ['tab' => 'courier']));

        $this->assertEquals('https://custom-redx.example.test/v1.0.0-beta', Setting::get('redx_base_url'));
        $this->assertEquals('https://custom-redx-fraud.example.test', Setting::get('redx_fraud_base_url'));
        $this->assertEquals('https://custom-pathao.example.test', Setting::get('pathao_base_url'));

        Http::fake([
            'https://custom-redx.example.test/v1.0.0-beta/pickup/stores' => Http::response([
                'pickup_stores' => [
                    ['id' => 42, 'name' => 'Nawarika Dhaka Hub'],
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->postJson(route('admin.settings.test-redx'), [
            'redx_base_url' => 'https://custom-redx.example.test/v1.0.0-beta',
            'redx_api_token' => 'rx_jwt_test_token',
        ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        Http::assertSent(fn ($req) => $req->url() === 'https://custom-redx.example.test/v1.0.0-beta/pickup/stores'
            && $req->hasHeader('API-ACCESS-TOKEN', 'Bearer rx_jwt_test_token'));
    }

    public function test_multi_courier_fraud_check_combines_steadfast_pathao_and_redx_directly(): void
    {
        $this->configureSteadfast();
        $this->configurePathao();
        Setting::updateOrCreate(['key' => 'redx_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'redx_phone'], ['value' => '01700000099']);
        Setting::updateOrCreate(['key' => 'redx_password'], ['value' => 'rx_secret']);
        Cache::forget('pathao_merchant_token_' . md5('merchant@example.test|https://merchant.pathao.com'));
        Cache::forget('redx_merchant_token_' . md5('01700000099'));

        $admin = $this->createAdmin();
        $order = Order::create([
            'order_number' => 'ORD-MULTI-1',
            'name' => 'Multi Courier Buyer',
            'phone' => '01712345678',
            'address' => 'Banani, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01712345678' => Http::response([
                'status' => 200,
                'phone' => '01712345678',
                'total_reports' => 0,
                'delivery_ratio' => 90,
                'cancellation_ratio' => 10,
                'return_ratio' => 10,
                'volume_band' => 'medium',
                'volume_range' => '10-24',
                'delivered_count' => null,
                'cancelled_count' => null,
                'fraud_categories' => [],
            ], 200),
            'https://merchant.pathao.com/api/v1/login' => Http::response([
                'access_token' => 'pt_merchant_tok',
            ], 200),
            'https://merchant.pathao.com/api/v1/user/success' => Http::response([
                'data' => [
                    'customer_rating' => 'excellent_customer',
                    'customer' => [
                        'total_delivery' => 10,
                        'successful_delivery' => 9,
                    ],
                ],
            ], 200),
            'https://api.redx.com.bd/v1/auth/login' => Http::response([
                'data' => ['accessToken' => 'rx_merchant_tok'],
            ], 200),
            'https://redx.com.bd/api/redx_se/admin/parcel/customer-success-return-rate*' => Http::response([
                'data' => [
                    'totalParcels' => 5,
                    'deliveredParcels' => 4,
                    'returnPercentage' => '20',
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Steadfast') && str_contains($msg, 'Pathao') && str_contains($msg, 'RedX'));

        $order->refresh();
        $this->assertTrue($order->fraud_check_data['couriers']['steadfast']['available']);
        $this->assertTrue($order->fraud_check_data['couriers']['pathao']['available']);
        $this->assertTrue($order->fraud_check_data['couriers']['redx']['available']);
        $this->assertEquals(15, $order->fraud_check_data['summary']['total_parcels']);
        $this->assertEquals(13, $order->fraud_check_data['summary']['total_delivered']);
        $this->assertEquals(2, $order->fraud_check_data['summary']['total_cancelled']);
        $this->assertEquals('low', $order->fraud_risk_level);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertStatus(200)
            ->assertSee('Steadfast')
            ->assertSee('Pathao')
            ->assertSee('RedX')
            ->assertSee('LOW RISK (SAFE)');

        $rendered = (new AdminNewOrderMail($order))->render();
        $this->assertStringContainsString('Pathao', $rendered);
        $this->assertStringContainsString('RedX', $rendered);
        $this->assertStringContainsString('90%', $rendered);
        $this->assertStringContainsString('80%', $rendered);
    }

    public function test_external_aggregator_bdcourier_format_fills_pathao_and_redx(): void
    {
        $this->configureSteadfast();
        Setting::updateOrCreate(['key' => 'fraud_check_provider_url'], ['value' => 'https://bdcourier.example.test/api/courier-check']);
        Setting::updateOrCreate(['key' => 'fraud_check_provider_key'], ['value' => 'agg_test_key']);

        $admin = $this->createAdmin();
        $order = Order::create([
            'order_number' => 'ORD-AGG-1',
            'name' => 'Agg Buyer',
            'phone' => '01911223344',
            'address' => 'Uttara, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01911223344' => Http::response([
                'status' => 200,
                'phone' => '01911223344',
                'total_reports' => 0,
                'delivery_ratio' => 85,
                'return_ratio' => 15,
                'volume_band' => 'low',
                'volume_range' => '1-9',
                'delivered_count' => null,
                'cancelled_count' => null,
            ], 200),
            'https://bdcourier.example.test/api/courier-check' => Http::response([
                'status' => 'success',
                'data' => [
                    'pathao' => ['total_parcel' => 8, 'success_parcel' => 7, 'cancelled_parcel' => 1, 'success_ratio' => 87.5],
                    'redx' => ['total_parcel' => 4, 'success_parcel' => 3, 'cancelled_parcel' => 1, 'success_ratio' => 75.0],
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertTrue($order->fraud_check_data['couriers']['pathao']['available']);
        $this->assertEquals(8, $order->fraud_check_data['couriers']['pathao']['total_parcels']);
        $this->assertNull($order->fraud_check_data['couriers']['pathao']['error']);
        $this->assertTrue($order->fraud_check_data['couriers']['redx']['available']);
        $this->assertEquals(4, $order->fraud_check_data['couriers']['redx']['total_parcels']);
        $this->assertNull($order->fraud_check_data['couriers']['redx']['error']);
    }

    public function test_custom_pathao_and_redx_base_urls_are_used_in_api_calls(): void
    {
        $this->configurePathao();
        Setting::updateOrCreate(['key' => 'pathao_base_url'], ['value' => 'https://pt-custom.example.test']);
        Setting::updateOrCreate(['key' => 'redx_fraud_base_url'], ['value' => 'https://rx-fraud-custom.example.test']);
        Setting::updateOrCreate(['key' => 'redx_api_token'], ['value' => 'rx_direct_jwt']);
        Setting::updateOrCreate(['key' => 'steadfast_api_key'], ['value' => '']);
        Setting::updateOrCreate(['key' => 'steadfast_secret_key'], ['value' => '']);
        Cache::forget('pathao_access_token_' . md5('pt_client_id|sandbox'));

        $admin = $this->createAdmin();
        Http::fake([
            'https://pt-custom.example.test/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'tok_custom', 'expires_in' => 3600], 200),
            'https://pt-custom.example.test/aladdin/api/v1/stores' => Http::response(['data' => ['data' => []]], 200),
            'https://rx-fraud-custom.example.test/api/redx_se/admin/parcel/customer-success-return-rate*' => Http::response([
                'data' => ['totalParcels' => 3, 'deliveredParcels' => 3, 'returnPercentage' => '0'],
            ], 200),
        ]);

        $this->actingAs($admin)->postJson(route('admin.settings.test-pathao'), [
            'pathao_environment' => 'sandbox',
            'pathao_base_url' => 'https://pt-custom.example.test',
            'pathao_client_id' => 'pt_client_id',
            'pathao_client_secret' => 'pt_client_secret',
            'pathao_username' => 'merchant@example.test',
            'pathao_password' => 'secretpass',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $res = app(\App\Services\RedxService::class)->fraudCheck('01799887766');
        $this->assertTrue($res['available']);
        $this->assertEquals(100.0, $res['success_rate']);

        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://pt-custom.example.test/aladdin/api/v1/stores'));
        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://rx-fraud-custom.example.test/api/redx_se/admin/parcel/customer-success-return-rate')
            && str_contains($req->url(), 'phoneNumber=8801799887766'));
    }

    public function test_disabled_pathao_and_redx_are_hidden_from_orders_ui_and_fraud_check(): void
    {
        $this->configureSteadfast();
        // Save credentials for Pathao and RedX, but keep both disabled
        $this->configurePathao();
        Setting::updateOrCreate(['key' => 'pathao_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'redx_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'redx_phone'], ['value' => '01700000099']);
        Setting::updateOrCreate(['key' => 'redx_password'], ['value' => 'rx_secret']);

        $admin = $this->createAdmin();
        $order = Order::create([
            'order_number' => 'ORD-DIS-1',
            'name' => 'Steadfast Only Buyer',
            'phone' => '01712345678',
            'address' => 'Mirpur, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
            // Pre-existing fraud data with unavailable Pathao/RedX rows
            'fraud_risk_level' => 'low',
            'fraud_risk_score' => 90,
            'fraud_check_data' => [
                'risk_level' => 'low',
                'risk_label' => 'LOW RISK (SAFE)',
                'summary' => ['success_rate' => 90, 'total_parcels' => 0, 'total_delivered' => 0, 'total_cancelled' => 0, 'fraud_reports' => 0],
                'couriers' => [
                    'steadfast' => ['available' => true, 'has_exact_counts' => false, 'success_rate' => 90, 'volume_range' => '10-24', 'error' => null],
                    'pathao' => ['available' => true, 'has_exact_counts' => false, 'success_rate' => null, 'source' => 'Pathao Merchant API', 'error' => null],
                    'redx' => ['available' => false, 'error' => 'RedX HTTP 403'],
                    'store_history' => ['available' => true, 'has_exact_counts' => true, 'total_parcels' => 0, 'total_delivered' => 0, 'total_cancelled' => 0, 'success_rate' => null, 'error' => null],
                ],
            ],
        ]);

        // Pre-existing order show view & email hide disabled Pathao/RedX rows (even old empty available=true) and Send to Pathao button
        $showRes = $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertStatus(200)
            ->assertSee('Send to Steadfast')
            ->assertDontSee('Send to Pathao')
            ->assertDontSee('Pathao HTTP 403')
            ->assertDontSee('RedX HTTP 403');
        $this->assertStringNotContainsString('>Pathao<', $showRes->getContent());
        $this->assertStringNotContainsString('>RedX<', $showRes->getContent());

        $preMail = (new AdminNewOrderMail($order))->render();
        $this->assertStringNotContainsString('Pathao HTTP 403', $preMail);
        $this->assertStringNotContainsString('RedX HTTP 403', $preMail);
        $this->assertStringNotContainsString('>Pathao<', $preMail);
        $this->assertStringNotContainsString('>RedX<', $preMail);

        // Orders index hides Pathao from bulk courier dropdown and row quick-send button
        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertStatus(200)
            ->assertSee('value="steadfast"', false)
            ->assertDontSee('value="pathao"', false)
            ->assertDontSee('Send Order #' . $order->order_number . ' to Pathao');

        // Direct POST to send-courier for disabled provider is blocked
        $this->actingAs($admin)->post(route('admin.orders.send-courier', $order), [
            'provider' => 'pathao',
        ])->assertRedirect()->assertSessionHas('error', fn ($msg) => str_contains($msg, 'disabled'));

        // Running fraud check queries ONLY Steadfast and omits Pathao/RedX from stored couriers
        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01712345678' => Http::response([
                'status' => 200,
                'phone' => '01712345678',
                'total_reports' => 0,
                'delivery_ratio' => 92,
                'return_ratio' => 8,
                'volume_band' => 'medium',
                'volume_range' => '10-24',
                'delivered_count' => null,
                'cancelled_count' => null,
            ], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.orders.fraud-check', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertArrayHasKey('steadfast', $order->fraud_check_data['couriers']);
        $this->assertArrayNotHasKey('pathao', $order->fraud_check_data['couriers']);
        $this->assertArrayNotHasKey('redx', $order->fraud_check_data['couriers']);

        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'merchant.pathao.com'));
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'redx.com.bd'));
    }

    public function test_webhook_cancellations_across_steadfast_pathao_and_redx_fire_capi_cancel_order_once(): void
    {
        $this->configureSteadfast();
        $this->configurePathao();
        Setting::updateOrCreate(['key' => 'redx_webhook_secret'], ['value' => 'rx_wh_secret_789']);
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1234567890']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'capi_test_token']);
        Cache::forget('site_settings');

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        $product = $this->createProduct(10, 499);

        // 1. Steadfast cancelled_return_proccessing + duplicate replay fires CancelOrder & restores stock ONCE
        $sfOrder = Order::create([
            'order_number' => 'ORD-CNL-SF',
            'name' => 'Steadfast Cancel',
            'phone' => '01711001122',
            'address' => 'Mirpur, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => 'SF-CNL-1',
        ]);
        $sfOrder->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 2,
        ]);

        $sfPayload = [
            'notification_type' => 'delivery_status',
            'consignment_id' => 'SF-CNL-1',
            'invoice' => 'ORD-CNL-SF',
            'status' => 'cancelled_return_proccessing',
        ];
        $this->withHeaders(['Authorization' => 'Bearer sf_wh_secret_123'])
            ->postJson(route('webhooks.steadfast'), $sfPayload)
            ->assertStatus(200);
        // Replay duplicate webhook — must NOT double-restore stock or double-fire CancelOrder
        $this->withHeaders(['Authorization' => 'Bearer sf_wh_secret_123'])
            ->postJson(route('webhooks.steadfast'), $sfPayload)
            ->assertStatus(200);

        $this->assertEquals('cancelled', $sfOrder->fresh()->status);
        $this->assertEquals(12, $product->fresh()->stock);

        // 2. Pathao event-only delivery-failed webhook fires CancelOrder
        $ptOrder = Order::create([
            'order_number' => 'ORD-CNL-PT',
            'name' => 'Pathao Cancel',
            'phone' => '01811001122',
            'address' => 'Banani, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'pathao',
            'courier_consignment_id' => 'PT-CNL-2',
        ]);
        $ptOrder->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 1,
        ]);

        $this->withHeaders(['X-PATHAO-Signature' => 'pt_wh_secret_456'])
            ->postJson(route('webhooks.pathao'), [
                'consignment_id' => 'PT-CNL-2',
                'merchant_order_id' => 'ORD-CNL-PT',
                'event' => 'order.delivery-failed',
            ])->assertStatus(202);

        $this->assertEquals('cancelled', $ptOrder->fresh()->status);

        // 3. RedX delivery-failed webhook fires CancelOrder
        $rxOrder = Order::create([
            'order_number' => 'ORD-CNL-RX',
            'name' => 'RedX Cancel',
            'phone' => '01911001122',
            'address' => 'Uttara, Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'shipped',
            'courier_provider' => 'redx',
            'courier_tracking_code' => 'RX-CNL-3',
        ]);
        $rxOrder->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 499,
            'quantity' => 1,
        ]);

        $this->withHeaders(['X-REDX-Signature' => 'rx_wh_secret_789'])
            ->postJson(route('webhooks.redx'), [
                'tracking_id' => 'RX-CNL-3',
                'merchant_invoice_id' => 'ORD-CNL-RX',
                'status' => 'delivery-failed',
            ])->assertStatus(200);

        $this->assertEquals('cancelled', $rxOrder->fresh()->status);

        $capiRequests = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'graph.facebook.com'))
            ->map(fn ($pair) => $pair[0]->data()['data'][0] ?? [])
            ->values();

        $this->assertCount(3, $capiRequests, 'Unexpected events: ' . $capiRequests->map(fn ($e) => ($e['event_name'] ?? '?') . ':' . ($e['event_id'] ?? '?'))->implode(', '));

        $sfEvent = $capiRequests->firstWhere('event_id', 'ORD-CNL-SF_cancel');
        $this->assertNotNull($sfEvent);
        $this->assertEquals('CancelOrder', $sfEvent['event_name']);
        $this->assertEquals('Steadfast Webhook', $sfEvent['custom_data']['cancel_source']);
        $this->assertNotEmpty($sfEvent['user_data']['ph']);

        $this->assertNotNull($capiRequests->firstWhere('event_id', 'ORD-CNL-PT_cancel'));
        $this->assertNotNull($capiRequests->firstWhere('event_id', 'ORD-CNL-RX_cancel'));
    }
}
