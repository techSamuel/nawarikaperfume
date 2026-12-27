<?php

namespace Tests\Feature;

use App\Models\AbandonedCheckout;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReviewScreenshot;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VisitorAnalyticsAndConversionTest extends TestCase
{
    use RefreshDatabase;

    private function createPerfume(string $name, string $slug, float $price, string $size = '15ml', string $gender = 'male'): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'single-perfumes'],
            ['name' => 'Single Perfumes', 'is_active' => true]
        );

        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'price' => $price,
            'stock' => 25,
            'delivery_charge' => 70,
            'gender' => $gender,
            'bottle_size' => $size,
            'is_active' => true,
        ]);
    }

    public function test_visitor_log_captures_traffic_source_utm_product_and_heartbeat_updates_duration_and_scroll(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $product = $this->createPerfume('Dior Sauvage 15ml', 'dior-sauvage-15ml-track', 349, '15ml');

        $res = $this->get('/product/' . $product->slug . '?fbclid=IwAR_TEST_999&utm_campaign=eid_combo_sale');
        $res->assertStatus(200);

        $log = VisitorLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('product', $log->page_type);
        $this->assertSame($product->id, $log->product_id);
        $this->assertSame('Facebook Ads', $log->traffic_source);
        $this->assertSame('eid_combo_sale', $log->utm_campaign);
        $this->assertSame('view_product', $log->funnel_stage);
        $this->assertNotEmpty($log->session_id);

        // Heartbeat ping updates stayed seconds and max scroll depth
        $ping = $this->postJson(route('api.visitor.ping'), [
            'duration' => 15,
            'scroll_depth' => 68,
        ]);
        $ping->assertOk()->assertJson([
            'success' => true,
            'total_seconds' => 15,
            'max_scroll_depth' => 68,
        ]);

        // Second ping accumulates duration and keeps the maximum scroll depth
        $ping2 = $this->postJson(route('api.visitor.ping'), [
            'duration' => 12,
            'scroll_depth' => 40,
        ]);
        $ping2->assertOk()->assertJson([
            'success' => true,
            'total_seconds' => 27,
            'max_scroll_depth' => 68,
        ]);
    }

    public function test_full_funnel_progression_abandoned_checkout_capture_bengali_phone_and_auto_recovery(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        Setting::updateOrCreate(['key' => 'fraud_check_auto_on_order'], ['value' => '0']);
        Cache::forget('site_settings');

        $product = $this->createPerfume('Creed Aventus 30ml', 'creed-aventus-30ml-funnel', 499, '30ml');

        // 1. View product
        $this->get('/product/' . $product->slug . '?utm_source=fb&utm_campaign=summer_offer')->assertOk();
        $this->assertSame('view_product', VisitorLog::latest('id')->first()->funnel_stage);

        // 2. Add to cart
        $this->postJson(route('cart.add', $product->id), ['quantity' => 1])->assertOk();
        $this->assertSame('add_to_cart', VisitorLog::latest('id')->first()->funnel_stage);

        // 3. Open Quick Checkout Sidebar
        $this->get(route('checkout.sidebar'))->assertOk();
        $this->assertSame('initiate_checkout', VisitorLog::latest('id')->first()->funnel_stage);

        // 4. Customer types Bengali phone digits in checkout -> AbandonedCheckout lead saved
        $this->postJson(route('api.meta.match'), [
            'name' => 'Rahim Uddin',
            'phone' => '০১৭১২৩৪৫৬৭৮',
            'address' => 'Dhanmondi 27, Dhaka',
        ])->assertOk();

        $this->assertSame('abandoned_lead', VisitorLog::latest('id')->first()->funnel_stage);
        $lead = AbandonedCheckout::latest('id')->first();
        $this->assertNotNull($lead);
        $this->assertSame('01712345678', $lead->phone);
        $this->assertSame('Rahim Uddin', $lead->name);
        $this->assertSame('pending', $lead->status);
        $this->assertStringContainsString('Creed Aventus 30ml', $lead->items_summary);
        $this->assertStringContainsString('https://wa.me/8801712345678?text=', (string) $lead->whatsapp_recovery_url);

        // 5. Customer submits order using Bengali phone digits -> succeeds, promotes to purchased, recovers lead
        $orderRes = $this->post(route('checkout.store'), [
            'name' => 'Rahim Uddin',
            'phone' => '০১৭১২৩৪৫৬৭৮',
            'address' => 'Dhanmondi 27, Dhaka',
        ]);
        $orderRes->assertRedirect();

        $order = Order::latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('01712345678', $order->phone);

        $this->assertSame('purchased', VisitorLog::latest('id')->first()->funnel_stage);
        $lead->refresh();
        $this->assertSame('recovered', $lead->status);
        $this->assertSame($order->id, $lead->recovered_order_id);
    }

    public function test_smart_checkout_fires_purchase_for_safe_orders_and_holds_purchase_for_high_risk_orders(): void
    {
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1769412337419122']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'EAATESTTOKEN12345']);
        Setting::updateOrCreate(['key' => 'meta_purchase_trigger_mode'], ['value' => 'smart_checkout']);
        Setting::updateOrCreate(['key' => 'fraud_check_auto_on_order'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'steadfast_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'steadfast_api_key'], ['value' => 'sf_test_key']);
        Setting::updateOrCreate(['key' => 'steadfast_secret_key'], ['value' => 'sf_test_secret']);
        Setting::updateOrCreate(['key' => 'steadfast_base_url'], ['value' => 'https://portal.packzy.com/api/v1']);
        Cache::forget('site_settings');

        $product = $this->createPerfume('Hawas Fire 15ml', 'hawas-fire-15ml-smart', 349, '15ml');

        // Case A: Safe customer (100% delivery ratio) -> Purchase fires immediately at checkout + confirmation page renders Pixel Purchase
        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01711112222' => Http::response([
                'status' => 200,
                'delivery_ratio' => 95,
                'return_ratio' => 5,
                'volume_band' => 'high',
                'volume_range' => '25+',
                'total_reports' => 0,
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        $this->postJson(route('cart.add', $product->id), ['quantity' => 1])->assertOk();
        $safeRes = $this->post(route('checkout.store'), [
            'name' => 'Safe Buyer',
            'phone' => '01711112222',
            'address' => 'Banani, Dhaka',
        ]);
        $safeRes->assertRedirect();

        $safeOrder = Order::where('phone', '01711112222')->first();
        $this->assertNotNull($safeOrder);
        $this->assertNotNull($safeOrder->capi_purchase_sent_at);

        Http::assertSent(function ($req) use ($safeOrder) {
            if (!str_contains($req->url(), 'graph.facebook.com')) {
                return false;
            }
            $event = $req->data()['data'][0] ?? [];
            return ($event['event_name'] ?? null) === 'Purchase'
                && ($event['event_id'] ?? null) === $safeOrder->order_number;
        });

        // Confirmation page also fires Pixel Purchase with matching eventID for deduplication
        $confirmView = $this->get(route('order.confirmation', $safeOrder->order_number));
        $confirmView->assertOk();
        $confirmView->assertSee("fbq('track', 'Purchase'", false);

        // Case B: High-risk customer (10% delivery, 90% return) -> Purchase is HELD until Admin confirms
        Http::fake([
            'https://portal.packzy.com/api/v1/fraud_check/score/01799998888' => Http::response([
                'status' => 200,
                'delivery_ratio' => 10,
                'return_ratio' => 90,
                'volume_band' => 'medium',
                'volume_range' => '10-25',
                'total_reports' => 2,
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        $this->postJson(route('cart.add', $product->id), ['quantity' => 1])->assertOk();
        $riskRes = $this->post(route('checkout.store'), [
            'name' => 'Risky Buyer',
            'phone' => '01799998888',
            'address' => 'Uttara, Dhaka',
        ]);
        $riskRes->assertRedirect();

        $riskOrder = Order::where('phone', '01799998888')->first();
        $this->assertNotNull($riskOrder);
        $this->assertSame('high', $riskOrder->fraud_risk_level);
        $this->assertNull($riskOrder->capi_purchase_sent_at);

        Http::assertNotSent(function ($req) use ($riskOrder) {
            if (!str_contains($req->url(), 'graph.facebook.com')) {
                return false;
            }
            $event = $req->data()['data'][0] ?? [];
            return ($event['event_name'] ?? null) === 'Purchase'
                && ($event['event_id'] ?? null) === $riskOrder->order_number;
        });
    }

    public function test_product_page_shows_sibling_bottle_size_switcher_social_proof_and_checkout_upsell_bar(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        Setting::updateOrCreate(['key' => 'free_delivery_threshold'], ['value' => '500']);
        Cache::forget('site_settings');

        $p5 = $this->createPerfume('Bleu de Chanel 5ml', 'bleu-de-chanel-5ml-cro', 149, '5ml');
        $p15 = $this->createPerfume('Bleu de Chanel 15ml', 'bleu-de-chanel-15ml-cro', 349, '15ml');
        $p30 = $this->createPerfume('Bleu de Chanel 30ml', 'bleu-de-chanel-30ml-cro', 499, '30ml');
        $upsell = $this->createPerfume('Versace Eros 6ml', 'versace-eros-6ml-cro', 199, '6ml');

        ReviewScreenshot::create([
            'image' => 'screenshots/proof-1.jpg',
            'caption' => 'Loved the scent',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Product page displays size switcher, social proof strip, delivery reassurance, and mobile sticky bar
        $res = $this->get(route('product.show', $p15->slug));
        $res->assertOk();
        $res->assertSee('Choose Bottle Size');
        $res->assertSee('5ml');
        $res->assertSee('15ml');
        $res->assertSee('30ml');
        $res->assertSee('Customer Proofs');
        $res->assertSee('Order Now — Cash on Delivery');
        $res->assertSee('mobileStickyOrderBar', false);

        // Quick checkout sidebar shows Free Delivery progress bar, COD trust banner, and complementary mini upsells
        $this->postJson(route('cart.add', $p15->id), ['quantity' => 1])->assertOk();
        $sidebar = $this->get(route('checkout.sidebar'));
        $sidebar->assertOk();
        $sidebar->assertSee('FREE Delivery');
        $sidebar->assertSee('Cash on Delivery');
        $sidebar->assertSee('Add a Pocket Scent');
        $sidebar->assertSee('quickUpsellAdd(', false);
        // Should not suggest another Bleu de Chanel variant as upsell when Bleu de Chanel is already in cart
        $sidebar->assertDontSee('Bleu de Chanel 5ml');
    }

    public function test_admin_visitor_dashboard_shows_funnel_top_products_abandoned_leads_and_allows_status_updates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createPerfume('YSL Black Opium 15ml', 'ysl-black-opium-15ml-dash', 349, '15ml', 'female');

        VisitorLog::create([
            'ip_address' => '103.10.20.30',
            'session_id' => 'sess_fb_001',
            'user_type' => 'Guest',
            'device_type' => 'Mobile',
            'browser' => 'Chrome',
            'platform' => 'Android',
            'country' => 'Bangladesh',
            'url' => route('product.show', $product->slug),
            'page_type' => 'product',
            'product_id' => $product->id,
            'traffic_source' => 'Facebook Ads',
            'utm_campaign' => 'winter_perfume_ad',
            'funnel_stage' => 'initiate_checkout',
            'duration_seconds' => 45,
            'max_scroll_depth' => 82,
            'visited_at' => now(),
        ]);

        $lead = AbandonedCheckout::create([
            'session_id' => 'sess_fb_001',
            'ip_address' => '103.10.20.30',
            'name' => 'Farhana Akter',
            'phone' => '01812345678',
            'address' => 'Mirpur 10, Dhaka',
            'cart_items' => [['name' => 'YSL Black Opium 15ml', 'quantity' => 1, 'price' => 349]],
            'cart_total' => 419,
            'item_count' => 1,
            'traffic_source' => 'Facebook Ads',
            'status' => 'pending',
            'last_activity_at' => now(),
        ]);

        $res = $this->actingAs($admin)->get(route('admin.visitors.index'));
        $res->assertOk();
        $res->assertSee('Visitor-to-Purchase Conversion Funnel');
        $res->assertSee('Abandoned Checkout Leads');
        $res->assertSee('Top Explored Products (Views vs Orders)');
        $res->assertSee('Farhana Akter');
        $res->assertSee('01812345678');
        $res->assertSee('WhatsApp Recover');
        $res->assertSee('YSL Black Opium 15ml');
        $res->assertSee('Facebook Ads');
        $res->assertSee('winter_perfume_ad');

        // Mark abandoned lead as contacted
        $patchRes = $this->actingAs($admin)->patch(route('admin.visitors.abandoned.status', $lead->id), [
            'status' => 'contacted',
        ]);
        $patchRes->assertRedirect();
        $this->assertSame('contacted', $lead->fresh()->status);
    }

    public function test_visitor_log_accurately_detects_google_ads_tiktok_ads_instagram_ads_shopping_youtube_messenger_and_referrals(): void
    {
        $cases = [
            // [query, referer, user_agent, expected_source, expected_utm_source]
            ['?gclid=CjwKCAiA_TEST', '', 'Mozilla/5.0 Chrome/120', 'Google Ads', 'google'],
            ['?gbraid=0AAAAAD_IOS_TEST&utm_campaign=pmax_bd', '', 'Mozilla/5.0 Safari/605', 'Google Ads', 'google'],
            ['?wbraid=Ck8KCAiA_WBRAID', '', 'Mozilla/5.0 Safari/605', 'Google Ads', 'google'],
            ['?gad_source=1', '', 'Mozilla/5.0 Chrome/120', 'Google Ads', 'google'],
            ['?utm_source=google&utm_medium=cpc&utm_campaign=search_brand', '', 'Mozilla/5.0 Chrome/120', 'Google Ads', 'google'],
            ['?srsltid=AfmBOoq_FREE_LISTING', '', 'Mozilla/5.0 Chrome/120', 'Google Shopping', 'google_shopping'],
            ['', 'https://www.google.com/', 'Mozilla/5.0 Chrome/120', 'Google', 'google'],
            ['?ttclid=E.C.P.TIKTOK_AD_123&utm_campaign=tt_perfume', '', 'Mozilla/5.0 Chrome/120', 'TikTok Ads', 'tiktok'],
            ['', 'https://www.tiktok.com/@nawarika', 'Mozilla/5.0 Chrome/120', 'TikTok', 'tiktok'],
            ['', '', 'Mozilla/5.0 BytedanceWebview/d8a21c6', 'TikTok', 'tiktok_app'],
            ['?fbclid=IwAR_IG_AD&utm_source=ig', '', 'Mozilla/5.0 Chrome/120', 'Instagram Ads', 'ig'],
            ['?fbclid=IwAR_IG_WEBVIEW', '', 'Mozilla/5.0 Instagram 310.0 Android', 'Instagram Ads', 'instagram'],
            ['', 'https://l.instagram.com/', 'Mozilla/5.0 Chrome/120', 'Instagram', 'instagram'],
            ['', 'https://youtu.be/abc123', 'Mozilla/5.0 Chrome/120', 'YouTube', 'youtube'],
            ['?utm_source=youtube&utm_medium=cpc', '', 'Mozilla/5.0 Chrome/120', 'YouTube Ads', 'youtube'],
            ['', 'https://l.messenger.com/', 'Mozilla/5.0 Chrome/120', 'Messenger', 'messenger'],
            ['?msclkid=BING_CLICK_77', '', 'Mozilla/5.0 Edge/120', 'Bing Ads', 'bing'],
            ['?utm_source=newsletter&utm_medium=email', '', 'Mozilla/5.0 Chrome/120', 'Email', 'newsletter'],
            ['', 'https://www.prothomalo.com/lifestyle', 'Mozilla/5.0 Chrome/120', 'Referral', 'prothomalo.com'],
        ];

        foreach ($cases as $idx => [$query, $referer, $ua, $expectedSource, $expectedUtmSource]) {
            $this->flushSession();
            Cache::flush();
            $this->withHeaders([
                'User-Agent' => $ua,
                'Referer' => $referer,
            ])->get('/shop' . $query)->assertOk();

            $log = VisitorLog::latest('id')->firstOrFail();
            $this->assertSame($expectedSource, $log->traffic_source, "Case #{$idx} ({$query} | {$referer} | {$ua}) expected {$expectedSource}");
            $this->assertSame($expectedUtmSource, $log->utm_source, "Case #{$idx} utm_source mismatch");
        }

        // Admin Visitor Dashboard renders new ad channel labels & external referral domain
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.visitors.index'))
            ->assertOk()
            ->assertSee('Google Ads')
            ->assertSee('Google Shopping')
            ->assertSee('TikTok Ads')
            ->assertSee('Instagram Ads')
            ->assertSee('prothomalo.com');
    }
}
