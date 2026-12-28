<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SpeedSeoAndMetaEmqTest extends TestCase
{
    use RefreshDatabase;

    private function configureMeta(): void
    {
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1769412337419122']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'EAATESTTOKEN12345']);
        Setting::updateOrCreate(['key' => 'site_name'], ['value' => 'Nawarika']);
        Setting::updateOrCreate(['key' => 'custom_combo_enabled'], ['value' => '1']);
        Cache::forget('site_settings');
        Cache::forget('sitemap_xml_v1');
    }

    public function test_sitemap_xml_lists_active_pages_categories_and_products_with_images(): void
    {
        $this->configureMeta();
        $cat = Category::create(['name' => 'Test Cat', 'slug' => 'test-cat-seo', 'is_active' => true]);
        $activeProduct = Product::create([
            'category_id' => $cat->id,
            'name' => 'Active SEO Perfume',
            'slug' => 'active-seo-perfume',
            'price' => 349,
            'stock' => 10,
            'image' => 'products/active-seo.jpg',
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $cat->id,
            'name' => 'Hidden Inactive Perfume',
            'slug' => 'hidden-inactive-perfume',
            'price' => 349,
            'stock' => 10,
            'is_active' => false,
        ]);

        $res = $this->get('/sitemap.xml');
        $res->assertStatus(200);
        $this->assertStringContainsString('application/xml', (string) $res->headers->get('Content-Type'));
        $res->assertSee(route('home'), false);
        $res->assertSee(route('shop'), false);
        $res->assertSee(route('custom-combo.index'), false);
        $res->assertSee(route('shop', ['category' => 'test-cat-seo']), false);
        $res->assertSee(route('product.show', $activeProduct->slug), false);
        $res->assertSee('<image:loc>' . asset('uploads/products/active-seo.jpg') . '</image:loc>', false);
        $res->assertDontSee('hidden-inactive-perfume', false);
    }

    public function test_google_merchant_feed_xml_outputs_valid_gmc_attributes_and_shipping(): void
    {
        $this->configureMeta();
        Setting::updateOrCreate(['key' => 'global_delivery_charge'], ['value' => '70']);
        Cache::forget('site_settings');

        $cat = Category::create(['name' => '15ml', 'slug' => '15ml-gmc', 'is_active' => true]);
        $active = Product::create([
            'category_id' => $cat->id,
            'name' => 'Nawarika Azure Woods & Citrus 15ml',
            'perfume_name' => 'Azure Woods',
            'gender' => 'male',
            'bottle_size' => '15ml',
            'scent_notes' => 'Grapefruit, Lemon, Mint, Cedarwood',
            'fragrance_family' => 'Fresh Woody',
            'occasion' => 'Daily & Office',
            'slug' => 'nawarika-azure-woods-15ml-gmc',
            'description' => "Long lasting fresh & woody perfume.\nCash on Delivery across Bangladesh.",
            'price' => 450,
            'sale_price' => 349,
            'delivery_charge' => 70,
            'stock' => 12,
            'image' => 'products/azure-main.jpg',
            'gallery' => ['products/azure-extra.jpg'],
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $cat->id,
            'name' => 'Inactive Hidden GMC Item',
            'slug' => 'inactive-hidden-gmc-item',
            'price' => 299,
            'stock' => 5,
            'is_active' => false,
        ]);

        $res = $this->get('/google-merchant-feed.xml');
        $res->assertOk();
        $this->assertStringContainsString('application/xml', (string) $res->headers->get('Content-Type'));

        $xml = @simplexml_load_string($res->getContent());
        $this->assertNotFalse($xml, 'Google Merchant feed must be well-formed UTF-8 XML');

        $gNs = 'http://base.google.com/ns/1.0';
        $found = null;
        foreach ($xml->channel->item as $item) {
            $g = $item->children($gNs);
            $this->assertNotSame('Inactive Hidden GMC Item', (string) $g->title);
            if ((string) $g->id === (string) $active->id) {
                $found = $g;
            }
        }

        $this->assertNotNull($found, 'Active product must appear in Google Merchant feed');
        $this->assertSame('Nawarika Azure Woods & Citrus 15ml', (string) $found->title);
        $this->assertSame(route('product.show', $active->slug), (string) $found->link);
        $this->assertSame(asset('uploads/products/azure-main.jpg'), (string) $found->image_link);
        $this->assertSame(asset('uploads/products/azure-extra.jpg'), (string) $found->additional_image_link);
        $this->assertSame('in_stock', (string) $found->availability);
        $this->assertSame('450.00 BDT', (string) $found->price);
        $this->assertSame('349.00 BDT', (string) $found->sale_price);
        $this->assertNotEmpty((string) $found->sale_price_effective_date);
        $this->assertSame('Nawarika', (string) $found->brand);
        $this->assertSame('new', (string) $found->condition);
        $this->assertSame('no', (string) $found->identifier_exists);
        $this->assertSame('479', (string) $found->google_product_category);
        $this->assertSame('male', (string) $found->gender);
        $this->assertSame('adult', (string) $found->age_group);
        $this->assertSame('15ml', (string) $found->size);
        $this->assertSame('15 ml', (string) $found->unit_pricing_measure);
        $this->assertSame('100 ml', (string) $found->unit_pricing_base_measure);
        $this->assertSame('azure-woods-male', (string) $found->item_group_id);
        $this->assertGreaterThanOrEqual(3, count($found->product_highlight));
        $this->assertGreaterThanOrEqual(2, count($found->product_detail));

        $shipG = $found->shipping->children($gNs);
        $this->assertSame('BD', (string) $shipG->country);
        $this->assertSame('70.00 BDT', (string) $shipG->price);
    }

    public function test_google_product_reviews_feed_customer_review_submission_moderation_and_ga4_gads_tracking(): void
    {
        $this->configureMeta();
        Setting::updateOrCreate(['key' => 'ga4_measurement_id'], ['value' => 'G-NAWARIKA01']);
        Setting::updateOrCreate(['key' => 'google_ads_id'], ['value' => 'AW-123456789']);
        Setting::updateOrCreate(['key' => 'google_ads_purchase_label'], ['value' => 'PURCHASE_LBL_01']);
        Cache::forget('site_settings');

        $cat = Category::create(['name' => '15ml', 'slug' => '15ml-rev', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Nawarika Deep Marine 15ml',
            'slug' => 'nawarika-deep-marine-15ml-rev',
            'price' => 349,
            'stock' => 20,
            'is_active' => true,
        ]);

        // 1. Honeypot spam submission is ignored
        $this->post(route('product.reviews.submit', $product->slug), [
            'customer_name' => 'Spam Bot',
            'rating' => 5,
            'review_text' => 'Buy spam links here right now!',
            'website' => 'https://spam.example',
        ])->assertRedirect();
        $this->assertSame(0, ProductReview::where('product_id', $product->id)->count());

        // 2. Genuine customer submits review -> saved as pending (is_approved=false), excluded from feed
        $this->post(route('product.reviews.submit', $product->slug), [
            'customer_name' => 'Mahmudul Hasan',
            'rating' => 5,
            'review_text' => 'খুব সুন্দর ফ্রেশ ঘ্রাণ, অফিসে সারাদিন থাকে। ডেলিভারিও দ্রুত পেয়েছি।',
        ])->assertRedirect(route('product.show', $product->slug) . '#tab-reviews');

        $review = ProductReview::where('product_id', $product->id)->firstOrFail();
        $this->assertFalse((bool) $review->is_approved);

        $beforeApproveXml = $this->get('/google-product-reviews.xml');
        $beforeApproveXml->assertOk();
        $beforeApproveXml->assertDontSee('Mahmudul Hasan');

        // 3. Admin approves review -> immediately appears in Google Product Reviews XML v2.3 feed
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.product-reviews.toggle', $review))
            ->assertRedirect();
        $this->assertTrue((bool) $review->fresh()->is_approved);

        $afterApproveRes = $this->get('/google-product-reviews.xml');
        $afterApproveRes->assertOk();
        $this->assertStringContainsString('application/xml', (string) $afterApproveRes->headers->get('Content-Type'));
        $xml = @simplexml_load_string($afterApproveRes->getContent());
        $this->assertNotFalse($xml, 'Google Product Reviews XML v2.3 must be well-formed');
        $this->assertSame('2.3', (string) $xml->version);
        $this->assertSame('Nawarika', (string) $xml->publisher->name);
        $afterApproveRes->assertSee('Mahmudul Hasan');
        $afterApproveRes->assertSee('<sku>' . $product->id . '</sku>', false);
        $afterApproveRes->assertSee('overall min="1" max="5">5</overall>', false);

        // 4. GA4 + Google Ads gtag.js loads once, fires view_item on product, and purchase + conversion on confirmation
        $prodRes = $this->get(route('product.show', $product->slug));
        $prodRes->assertOk();
        $this->assertSame(1, substr_count($prodRes->getContent(), 'googletagmanager.com/gtag/js?id=G-NAWARIKA01'));
        $prodRes->assertSee("gtag('config', 'G-NAWARIKA01')", false);
        $prodRes->assertSee("gtag('config', 'AW-123456789')", false);
        $prodRes->assertSee("gtag('event', 'view_item'", false);
        $prodRes->assertSee('Write a Customer Review');

        $order = Order::create([
            'order_number' => 'ORD-GA4-999',
            'name' => 'Mahmudul Hasan',
            'phone' => '01711223344',
            'address' => 'Dhanmondi, Dhaka',
            'city' => 'Dhaka',
            'subtotal' => 349,
            'shipping' => 70,
            'total' => 419,
            'status' => 'confirm',
            'payment_method' => 'cod',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 349,
            'quantity' => 1,
        ]);

        $confRes = $this->get(route('order.confirmation', $order->order_number));
        $confRes->assertOk();
        $confRes->assertSee("gtag('event', 'purchase'", false);
        $confRes->assertSee("send_to: 'AW-123456789/PURCHASE_LBL_01'", false);
    }

    public function test_robots_txt_blocks_private_paths_and_declares_sitemap(): void
    {
        $content = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Disallow: /admin', $content);
        $this->assertStringContainsString('Disallow: /checkout', $content);
        $this->assertStringContainsString('Sitemap: https://nawarika.store/sitemap.xml', $content);
    }

    public function test_product_page_has_rich_seo_schema_fast_lcp_and_no_swiper(): void
    {
        $this->configureMeta();
        $cat = Category::create(['name' => '30ml', 'slug' => '30ml-seo', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'SEO Masterpiece 30ml',
            'slug' => 'seo-masterpiece-30ml',
            'description' => 'Long lasting luxury perfume.',
            'price' => 499,
            'delivery_charge' => 70,
            'stock' => 15,
            'image' => 'products/seo-masterpiece.jpg',
            'is_active' => true,
        ]);
        ProductReview::create([
            'product_id' => $product->id,
            'customer_name' => 'Tariq',
            'rating' => 5,
            'review_text' => 'Amazing longevity!',
            'is_approved' => true,
        ]);

        $res = $this->get(route('product.show', $product->slug));
        $res->assertStatus(200);
        $res->assertSee('<link rel="canonical" href="' . route('product.show', $product->slug) . '">', false);
        $res->assertSee('<meta property="og:image" content="' . asset('uploads/products/seo-masterpiece.jpg') . '">', false);
        $res->assertSee('OfferShippingDetails', false);
        $res->assertSee('aggregateRating', false);
        $res->assertSee('BreadcrumbList', false);
        $res->assertSee('"validFrom":', false);
        $res->assertSee('"returnFees":"https://schema.org/FreeReturn"', false);
        $res->assertSee('fetchpriority="high"', false);
        $res->assertDontSee('swiper-bundle.min.js', false);
        $res->assertDontSee('swiper-bundle.min.css', false);

        // Verify valid Merchant listings JSON-LD structure on product Offer
        preg_match_all('/<script type="application\/ld\+json">\s*(\{.*?\})\s*<\/script>/s', $res->getContent(), $jsonLdMatches);
        $productNode = null;
        foreach ($jsonLdMatches[1] ?? [] as $rawJson) {
            $decoded = json_decode($rawJson, true);
            if (!is_array($decoded)) {
                continue;
            }
            foreach ($decoded['@graph'] ?? [$decoded] as $node) {
                if (($node['@type'] ?? null) === 'Product') {
                    $productNode = $node;
                    break 2;
                }
            }
        }
        $this->assertNotNull($productNode, 'Product JSON-LD node must be present');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', (string) ($productNode['offers']['validFrom'] ?? ''));
        $this->assertSame('https://schema.org/FreeReturn', $productNode['offers']['hasMerchantReturnPolicy']['returnFees'] ?? null);
    }

    public function test_home_page_has_h1_global_schema_faq_schema_non_blocking_fonts_and_no_legacy_brand(): void
    {
        $this->configureMeta();
        $cat = Category::create(['name' => 'Home Cat', 'slug' => 'home-cat-seo', 'is_active' => true]);
        Product::create([
            'category_id' => $cat->id,
            'name' => 'Home Video Product',
            'slug' => 'home-video-product',
            'price' => 300,
            'stock' => 5,
            'is_active' => true,
            'is_featured' => true,
            'videos' => ['products/videos/demo.mp4'],
        ]);

        $res = $this->get(route('home'));
        $res->assertStatus(200);
        $res->assertSee('<h1 class="hero-headline">', false);
        $res->assertSee('Organization', false);
        $res->assertSee('SearchAction', false);
        $res->assertSee('FAQPage', false);
        $res->assertSee('rel="preconnect" href="https://fonts.googleapis.com"', false);
        $res->assertSee('media="print" onload="this.media=\'all\'"', false);
        $res->assertSee('preload="none"', false);
        // Single/fallback hero slide avoids loading unused 140KB Swiper CDN
        $res->assertDontSee('swiper-bundle.min.js', false);
        $res->assertDontSee('HT Bazar', false);

        // Multi-slide hero loads Swiper deferred
        Setting::updateOrCreate(['key' => 'slider_1_image'], ['value' => 'settings/s1.webp']);
        Setting::updateOrCreate(['key' => 'slider_2_image'], ['value' => 'settings/s2.webp']);
        Cache::flush();
        $this->get(route('home'))
            ->assertStatus(200)
            ->assertSee('defer src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"', false);
    }

    public function test_transactional_and_search_pages_emit_noindex(): void
    {
        $this->configureMeta();

        $this->get(route('cart.index'))->assertStatus(200)->assertSee('noindex, nofollow', false);
        $this->get(route('wishlist.index'))->assertStatus(200)->assertSee('noindex, nofollow', false);
        $this->get(route('shop', ['search' => 'sauvage']))->assertStatus(200)->assertSee('noindex, follow', false);

        $cat = Category::create(['name' => 'CO Cat', 'slug' => 'co-cat', 'is_active' => true]);
        $p = Product::create(['category_id' => $cat->id, 'name' => 'CO Item', 'slug' => 'co-item', 'price' => 199, 'stock' => 10, 'is_active' => true]);
        $this->post(route('cart.add', $p->id), ['quantity' => 1]);
        $this->get(route('checkout.index'))->assertStatus(200)->assertSee('noindex, nofollow', false);
    }

    public function test_server_side_pageview_capi_deduplicates_with_pixel_and_reads_cf_ip(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $res = $this->withHeaders([
            'CF-Connecting-IP' => '103.111.222.33',
            'User-Agent' => 'Mozilla/5.0 RealVisitorBrowser',
        ])->get(route('home'));

        $res->assertStatus(200);
        preg_match("/fbq\('track', 'PageView', \{\}, \{ eventID: '(pv_[a-f0-9]+)' \}\);/", $res->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'Expected PageView eventID in rendered HTML');
        $pixelEventId = $matches[1];

        Http::assertSent(function ($request) use ($pixelEventId) {
            $event = $request->data()['data'][0] ?? [];
            $ud = $event['user_data'] ?? [];
            return str_contains($request->url(), 'v21.0/1769412337419122/events')
                && ($event['event_name'] ?? null) === 'PageView'
                && ($event['event_id'] ?? null) === $pixelEventId
                && ($ud['client_ip_address'] ?? null) === '103.111.222.33'
                && !empty($ud['fbp'])
                && !empty($ud['external_id'][0]);
        });
    }

    public function test_progressive_checkout_match_api_merges_hashed_pii_into_subsequent_add_to_cart(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $matchRes = $this->postJson(route('api.meta.match'), [
            'name' => 'Ariful Islam',
            'phone' => '01799887766',
            'email' => 'Ariful@Example.com',
            'address' => 'Mirpur 10, Dhaka 1216',
        ]);

        $matchRes->assertStatus(200)
            ->assertCookie('_meta_ud')
            ->assertJson([
                'success' => true,
                'match' => [
                    'em' => hash('sha256', 'ariful@example.com'),
                    'ph' => hash('sha256', '8801799887766'),
                    'fn' => hash('sha256', 'ariful'),
                    'ln' => hash('sha256', 'islam'),
                    'ct' => hash('sha256', 'dhaka'),
                    'st' => hash('sha256', 'dhaka'),
                    'zp' => hash('sha256', '1216'),
                ],
            ]);

        $cat = Category::create(['name' => 'ATC Cat', 'slug' => 'atc-cat', 'is_active' => true]);
        $p = Product::create(['category_id' => $cat->id, 'name' => 'ATC Perfume', 'slug' => 'atc-perfume', 'price' => 349, 'stock' => 10, 'is_active' => true]);

        $this->postJson(route('cart.add', $p->id), [
            'quantity' => 1,
            'fbp' => 'fb.1.1700000000000.1234567890',
        ])->assertStatus(200);

        Http::assertSent(function ($request) {
            $event = $request->data()['data'][0] ?? [];
            $ud = $event['user_data'] ?? [];
            return ($event['event_name'] ?? null) === 'AddToCart'
                && ($ud['em'][0] ?? null) === hash('sha256', 'ariful@example.com')
                && ($ud['ph'][0] ?? null) === hash('sha256', '8801799887766')
                && ($ud['fn'][0] ?? null) === hash('sha256', 'ariful')
                && ($ud['ln'][0] ?? null) === hash('sha256', 'islam')
                && ($ud['ct'][0] ?? null) === hash('sha256', 'dhaka')
                && ($ud['st'][0] ?? null) === hash('sha256', 'dhaka')
                && ($ud['zp'][0] ?? null) === hash('sha256', '1216')
                && !empty($event['custom_data']['contents'][0]['id']);
        });
    }

    public function test_custom_combo_add_to_cart_sends_capi_with_matching_event_id(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $pack = ComboPack::create([
            'name' => 'Test 2 Pcs 30ml Combo',
            'bottle_size' => '30ml',
            'item_count' => 2,
            'price' => 999,
            'is_active' => true,
        ]);
        $perfume = ComboPerfume::create([
            'name' => 'Combo Test Scent',
            'gender' => 'unisex',
            'is_active' => true,
        ]);

        $res = $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack->id,
            'perfumes' => [$perfume->id => 2],
            'quantity' => 1,
        ])->assertStatus(200);

        $eventId = $res->json('event_id');
        $this->assertNotEmpty($eventId);

        Http::assertSent(function ($request) use ($eventId, $pack) {
            $event = $request->data()['data'][0] ?? [];
            return ($event['event_name'] ?? null) === 'AddToCart'
                && ($event['event_id'] ?? null) === $eventId
                && ($event['custom_data']['content_ids'][0] ?? null) === 'combo_' . $pack->id;
        });
    }

    public function test_guest_order_persists_external_id_and_admin_purchase_capi_is_isolated(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $cat = Category::create(['name' => 'Guest Cat', 'slug' => 'guest-cat', 'is_active' => true]);
        $p = Product::create(['category_id' => $cat->id, 'name' => 'Guest Perfume', 'slug' => 'guest-perfume', 'price' => 499, 'stock' => 10, 'is_active' => true]);

        $this->post(route('cart.add', $p->id), ['quantity' => 1]);
        $this->post(route('checkout.store'), [
            'name' => 'Karim Ahmed',
            'phone' => '01611223344',
            'address' => 'Zindabazar, Sylhet 3100',
        ])->assertRedirect();

        $order = Order::latest()->firstOrFail();
        $this->assertNotEmpty($order->external_id);
        $this->assertEquals('sylhet', $order->city);

        $admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Admin Boss',
            'email' => 'admin.boss@internal.test',
        ]);

        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $this->actingAs($admin)->patch(route('admin.orders.update-status', $order), [
            'status' => 'confirm',
        ])->assertRedirect();

        Http::assertSent(function ($request) use ($order) {
            $event = $request->data()['data'][0] ?? [];
            $ud = $event['user_data'] ?? [];
            return ($event['event_name'] ?? null) === 'Purchase'
                && ($ud['external_id'][0] ?? null) === hash('sha256', $order->external_id)
                && ($ud['ph'][0] ?? null) === hash('sha256', '8801611223344')
                && ($ud['fn'][0] ?? null) === hash('sha256', 'karim')
                && ($ud['ln'][0] ?? null) === hash('sha256', 'ahmed')
                && ($ud['ct'][0] ?? null) === hash('sha256', 'sylhet')
                && ($ud['st'][0] ?? null) === hash('sha256', 'sylhet')
                && ($ud['zp'][0] ?? null) === hash('sha256', '3100')
                && empty($ud['em']);
        });
    }

    public function test_search_console_indexing_hygiene_blocks_redirects_soft404_and_duplicates(): void
    {
        $this->configureMeta();

        // 1. robots.txt blocks redirect/API/live endpoints
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Disallow: /language/', $robots);
        $this->assertStringContainsString('Disallow: /track-order', $robots);
        $this->assertStringContainsString('Disallow: /checkout/sidebar', $robots);
        $this->assertStringContainsString('Disallow: /*?live=1', $robots);

        // 2. .htaccess enforces canonical non-www HTTPS redirect
        $htaccess = file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]', $htaccess);

        // 3. Language switcher links carry rel="nofollow" and redirect sends X-Robots-Tag: noindex, nofollow
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertSee('rel="nofollow"', false);
        $langRes = $this->from(route('home'))->get(route('language.switch', 'en'));
        $langRes->assertRedirect();
        $this->assertSame('noindex, nofollow', $langRes->headers->get('X-Robots-Tag'));

        // 4. Non-JSON GET /track-order with empty query redirects cleanly instead of 400 crawler error
        $trackBotRes = $this->get(route('order.track'));
        $trackBotRes->assertRedirect(route('order.track.page'));
        $this->assertSame('noindex, nofollow', $trackBotRes->headers->get('X-Robots-Tag'));

        // 5. Auth pages & /track emit noindex + canonical
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<link rel="canonical"', false);
        $this->get(route('order.track.page'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        // 6. Invalid category slug returns 404 (not Soft 404 200), and faceted shop filters emit noindex, follow
        $this->get(route('shop', ['category' => 'non-existent-category-slug']))->assertNotFound();
        $this->get(route('shop', ['gender' => 'male']))->assertOk()->assertSee('noindex, follow', false);

        // 7. Empty category is excluded from sitemap.xml (prevents Soft 404)
        Category::create(['name' => 'Empty Cat', 'slug' => 'empty-cat-no-products', 'is_active' => true]);
        Cache::forget('sitemap_xml_v1');
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $sitemap->assertDontSee('empty-cat-no-products', false);
    }

    public function test_pixel_and_capi_audit_fixes_viewcontent_js_combo_dedup_search_contact_subscribe_and_upsell_purchase(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $this->configureMeta();
        Setting::updateOrCreate(['key' => 'meta_purchase_trigger_mode'], ['value' => 'all_checkout']);
        Setting::updateOrCreate(['key' => 'fraud_check_auto_on_order'], ['value' => '0']);
        Cache::forget('site_settings');

        $cat = Category::firstOrCreate(['slug' => 'single-perfumes'], ['name' => 'Single Perfumes', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Dior Sauvage "Elixir" 15ml',
            'slug' => 'dior-sauvage-elixir-15ml-audit',
            'price' => 450,
            'stock' => 20,
            'delivery_charge' => 0,
            'is_active' => true,
        ]);
        $upsell = Product::create([
            'category_id' => $cat->id,
            'name' => 'Afnan 9pm 5ml',
            'slug' => 'afnan-9pm-5ml-audit',
            'price' => 149,
            'stock' => 10,
            'delivery_charge' => 70,
            'is_active' => true,
        ]);

        // 1. Product page ViewContent & GA4 view_item render valid JS strings (no HTML-escaped &quot;)
        $prodRes = $this->get(route('product.show', $product->slug));
        $prodRes->assertOk();
        $prodRes->assertSee('content_name: "Dior Sauvage \u0022Elixir\u0022 15ml"', false);
        $prodRes->assertSee('content_category: "Single Perfumes"', false);
        $prodRes->assertDontSee('content_name: &quot;', false);
        $prodRes->assertDontSee('item_name: &quot;', false);

        // 2. Global submit listener excludes #customComboAddForm / /cart/add-combo to prevent double AddToCart
        $prodRes->assertSee('form[action*="/cart/add"]:not(#customComboAddForm):not([action*="/cart/add-combo"])', false);

        // 3. Shop Search Pixel uses clean @json escaping (no HTML-escaped entities in JS string)
        $shopSearch = $this->get('/shop?search=' . urlencode('Dior "Best"'));
        $shopSearch->assertOk();
        $shopSearch->assertSee('search_string: "Dior \u0022Best\u0022"', false);

        // 4. Contact page does NOT fire Contact pixel on unrelated session('success'), DOES fire with contact_event_id
        $this->withSession(['success' => 'Some other flash'])->get(route('contact'))
            ->assertOk()
            ->assertDontSee("fbq('track', 'Contact'", false);
        $this->withSession(['contact_event_id' => 'cnt_test_123'])->get(route('contact'))
            ->assertOk()
            ->assertSee("fbq('track', 'Contact', {}, { eventID: \"cnt_test_123\" })", false);

        // 5. Subscribe CAPI sends currency & value matching Browser Pixel
        $this->postJson(route('subscribe'), ['email' => 'pixelcheck@example.com'])->assertOk();
        Http::assertSent(function ($req) {
            $event = $req->data()['data'][0] ?? [];
            return ($event['event_name'] ?? null) === 'Subscribe'
                && ($event['custom_data']['currency'] ?? null) === 'BDT'
                && (float) ($event['custom_data']['value'] ?? -1) === 0.0
                && ($event['custom_data']['content_name'] ?? null) === 'Newsletter Subscription';
        });

        // 6. Post-Order 1-click upsell fires deduplicated incremental Purchase CAPI + Browser Pixel when initial Purchase already fired
        $this->post(route('cart.add', $product->id), ['quantity' => 1])->assertRedirect();
        $this->post(route('checkout.store'), [
            'name' => 'Nadia Islam',
            'phone' => '01722334455',
            'address' => 'Banani, Dhaka',
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertNotNull($order->capi_purchase_sent_at);

        $upsellRes = $this->post(route('order.add-upsell', $order->order_number), [
            'product_id' => $upsell->id,
        ]);
        $upsellRes->assertRedirect(route('order.confirmation', $order->order_number));
        $upsellRes->assertSessionHas('post_upsell_purchase');

        $upsellItem = $order->items()->where('product_id', $upsell->id)->firstOrFail();
        $expectedUpsellEventId = $order->order_number . '_upsell_' . $upsellItem->id;

        Http::assertSent(function ($req) use ($expectedUpsellEventId, $upsell) {
            $event = $req->data()['data'][0] ?? [];
            return ($event['event_name'] ?? null) === 'Purchase'
                && ($event['event_id'] ?? null) === $expectedUpsellEventId
                && (float) ($event['custom_data']['value'] ?? 0) === 149.0
                && ($event['custom_data']['content_ids'][0] ?? null) === (string) $upsell->id;
        });

        // Confirmation page renders matching Browser Pixel incremental Purchase eventID
        $this->get(route('order.confirmation', $order->order_number))
            ->assertOk()
            ->assertSee($expectedUpsellEventId, false);
    }
}
