<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorLog;
use App\Services\ImageOptimizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FullSiteImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function makeCustomer(): User
    {
        return User::factory()->create(['role' => 'customer']);
    }

    public function test_security_routes_hardened_htaccess_headers_and_welcome_removed(): void
    {
        // Removed destructive routes return 404
        $this->get('/run-setup')->assertStatus(404);
        $this->get('/run-seed')->assertStatus(404);

        // Admin-protected maintenance routes redirect guests and block non-admins
        $this->get('/run-migrations')->assertRedirect('/login');
        $this->get('/clear-cache')->assertRedirect('/login');

        $customer = $this->makeCustomer();
        $this->actingAs($customer)->get('/run-migrations')->assertStatus(403);
        $this->actingAs($customer)->get('/clear-cache')->assertStatus(403);

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get('/clear-cache')->assertStatus(200)
            ->assertSee('All caches cleared successfully!');

        // Security headers in public/.htaccess
        $htaccess = file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('Strict-Transport-Security', $htaccess);
        $this->assertStringContainsString('X-Frame-Options "SAMEORIGIN"', $htaccess);
        $this->assertStringContainsString('Permissions-Policy', $htaccess);

        // Unused welcome.blade.php deleted
        $this->assertFileDoesNotExist(resource_path('views/welcome.blade.php'));
    }

    public function test_webp_image_optimizer_and_admin_maintenance_and_backup_tools(): void
    {
        Storage::fake('public');
        $optimizer = app(ImageOptimizationService::class);

        if (function_exists('imagewebp') && function_exists('imagecreatetruecolor')) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'naw_test_') . '.png';
            $im = imagecreatetruecolor(1600, 900);
            $bg = imagecolorallocate($im, 124, 58, 237);
            imagefill($im, 0, 0, $bg);
            imagepng($im, $tmpFile);
            imagedestroy($im);

            $uploaded = new UploadedFile($tmpFile, 'banner.png', 'image/png', null, true);
            $storedPath = $optimizer->storeOptimized($uploaded, 'products', 800, 82);

            $this->assertStringEndsWith('.webp', $storedPath);
            Storage::disk('public')->assertExists($storedPath);

            $info = @getimagesize(Storage::disk('public')->path($storedPath));
            $this->assertIsArray($info);
            $this->assertSame(800, $info[0]);
            @unlink($tmpFile);
        }

        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();

        // Guest/customer cannot download DB backup
        $this->get(route('admin.settings.backup-db'))->assertRedirect('/login');
        $this->actingAs($customer)->get(route('admin.settings.backup-db'))->assertStatus(403);

        // Admin gets valid JSON backup snapshot
        $backupRes = $this->actingAs($admin)->get(route('admin.settings.backup-db'));
        $backupRes->assertStatus(200);
        $this->assertStringContainsString('application/json', (string) $backupRes->headers->get('Content-Type'));
        $json = json_decode($backupRes->getContent(), true);
        $this->assertIsArray($json);
        $this->assertArrayHasKey('exported_at', $json);
        $this->assertArrayHasKey('tables', $json);
        $this->assertArrayHasKey('products', $json['tables']);
        $this->assertArrayHasKey('coupons', $json['tables']);

        // Admin General settings renders Maintenance & Backup panel + Sidebar shows Promo Codes
        $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'general']))
            ->assertStatus(200)
            ->assertSee('System Maintenance, WebP Optimization')
            ->assertSee('Download Database Backup')
            ->assertSee('Promo Codes');

        $this->actingAs($admin)->post(route('admin.settings.clear-cache'))
            ->assertRedirect()
            ->assertSessionHas('success');

        // Exercise full POST /admin/settings/optimize-images (including ReviewScreenshot & orphan pruning)
        Storage::disk('public')->put('products/single-orphan-test.png', 'orphan');
        $this->actingAs($admin)->post(route('admin.settings.optimize-images'))
            ->assertRedirect()
            ->assertSessionHas('success');
        Storage::disk('public')->assertMissing('products/single-orphan-test.png');
    }

    public function test_homepage_lcp_preload_conditional_swiper_fonts_ratings_and_category_seo_description(): void
    {
        Cache::flush();

        $cat = Category::create([
            'name' => 'Signature Luxury Perfumes',
            'slug' => 'signature-luxury-perfumes',
            'description' => 'Handpicked long-lasting luxury inspired fragrances crafted for Bangladesh weather.',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Test Crown Perfume 15ml',
            'slug' => 'test-crown-perfume-15ml',
            'description' => 'Rich aromatic scent',
            'price' => 399,
            'sale_price' => 349,
            'stock' => 15,
            'is_active' => true,
            'is_featured' => true,
            'image' => 'products/test-crown.webp',
        ]);

        ProductReview::create([
            'product_id' => $product->id,
            'customer_name' => 'Tanvir Ahmed',
            'rating' => 5,
            'review_text' => 'Super long lasting!',
            'is_approved' => true,
        ]);
        ProductReview::create([
            'product_id' => $product->id,
            'customer_name' => 'Farhana Rahman',
            'rating' => 5,
            'review_text' => 'Loved the scent.',
            'is_approved' => true,
        ]);

        // 1 slide only -> preload + fetchpriority="high" + sr-only H1 fallback + NO Swiper CDN
        Setting::updateOrCreate(['key' => 'slider_1_image'], ['value' => 'settings/hero-1.webp']);
        Setting::updateOrCreate(['key' => 'slider_1_title'], ['value' => '']);
        Setting::updateOrCreate(['key' => 'slider_2_image'], ['value' => '']);
        Setting::updateOrCreate(['key' => 'slider_3_image'], ['value' => '']);
        Cache::flush();

        $homeSingle = $this->get('/');
        $homeSingle->assertStatus(200)
            ->assertSee('<link rel="preload" as="image"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('<h1', false)
            ->assertSee('5.0')
            ->assertSee('(2)')
            ->assertSee('Outfit', false)
            ->assertSee('Hind+Siliguri', false)
            ->assertDontSee('Playfair+Display', false)
            ->assertDontSee('swiper-bundle.min.js', false);

        // 2 slides -> Swiper CDN is loaded
        Setting::updateOrCreate(['key' => 'slider_2_image'], ['value' => 'settings/hero-2.webp']);
        Cache::flush();

        $homeMulti = $this->get('/');
        $homeMulti->assertStatus(200)
            ->assertSee('swiper-bundle.min.js', false);

        // Category SEO description + Star rating on /shop?category=...
        $shop = $this->get('/shop?category=' . $cat->slug);
        $shop->assertStatus(200)
            ->assertSee('Handpicked long-lasting luxury inspired fragrances crafted for Bangladesh weather.')
            ->assertSee('5.0')
            ->assertSee('(2)');
    }

    public function test_visitor_log_excludes_xml_feeds(): void
    {
        VisitorLog::query()->delete();

        $this->get('/google-merchant-feed.xml')->assertStatus(200);
        $this->get('/google-product-reviews.xml')->assertStatus(200);

        $this->assertSame(0, VisitorLog::count());
    }

    public function test_product_page_shows_scent_profile_meter_delivery_eta_and_avoids_duplicate_wishlist_queries(): void
    {
        $cat = Category::firstOrCreate(['slug' => 'single-perfume'], ['name' => 'Single Perfume', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Bleu de Chanel Inspired Perfume for Men – 15ml Test',
            'slug' => 'bleu-test-15ml-cro',
            'description' => 'Fresh citrus woody fragrance.',
            'price' => 399,
            'sale_price' => 349,
            'stock' => 25,
            'bottle_size_ml' => 15,
            'fragrance_notes' => 'Fresh & Citrus, Woody',
            'occasion' => 'Daily & Office, Date Night',
            'is_active' => true,
        ]);

        DB::enableQueryLog();
        $res = $this->get(route('product.show', $product->slug));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $res->assertStatus(200)
            ->assertSee('scent-profile-meter', false)
            ->assertSee('7–8+ Hours')
            ->assertSee('~150–200')
            ->assertSee('live-delivery-eta', false)
            ->assertSee('Estimated delivery:')
            // Product name untouched (no forced trademark rename)
            ->assertSee('Bleu de Chanel Inspired Perfume for Men – 15ml Test');

        $wishlistSelects = collect($queries)->filter(fn($q) => str_contains(strtolower($q['query']), 'from "wishlists"') || str_contains(strtolower($q['query']), 'from `wishlists`'));
        // At most 2 queries (1 for nav badge on first cold session + 1 for ShopController $isInWishlist), NOT 4+
        $this->assertLessThanOrEqual(2, $wishlistSelects->count());
    }

    public function test_coupon_crud_validation_checkout_with_district_and_post_order_upsell(): void
    {
        Http::fake(['*' => Http::response(['status' => 200], 200)]);

        $admin = $this->makeAdmin();

        // 1. Admin creates promo code via CRUD
        $this->actingAs($admin)->post(route('admin.coupons.store'), [
            'code' => 'eid100',
            'type' => 'fixed',
            'value' => 100,
            'min_order_amount' => 500,
            'usage_limit' => 5,
            'is_active' => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $coupon = Coupon::where('code', 'EID100')->firstOrFail();
        $this->assertTrue($coupon->is_active);

        // Also create an expired coupon to test validation
        Coupon::create([
            'code' => 'OLD50',
            'type' => 'fixed',
            'value' => 50,
            'expires_at' => now()->subDay(),
            'is_active' => true,
        ]);

        // Toggle & re-enable works
        $this->actingAs($admin)->patch(route('admin.coupons.toggle', $coupon))->assertRedirect();
        $this->assertFalse($coupon->fresh()->is_active);
        $this->actingAs($admin)->patch(route('admin.coupons.toggle', $coupon))->assertRedirect();
        $this->assertTrue($coupon->fresh()->is_active);

        // Switch to guest shopper
        auth()->logout();

        $cat = Category::firstOrCreate(['slug' => 'single-perfumes'], ['name' => 'Single Perfumes', 'is_active' => true]);
        $mainProduct = Product::create([
            'category_id' => $cat->id,
            'name' => 'Luxury Signature Combo',
            'slug' => 'luxury-signature-combo-test',
            'price' => 1000,
            'stock' => 10,
            'delivery_charge' => 0,
            'is_active' => true,
        ]);
        $pocketUpsell = Product::create([
            'category_id' => $cat->id,
            'name' => 'Pocket Mini Scent 5ml',
            'slug' => 'pocket-mini-scent-5ml-test',
            'price' => 149,
            'stock' => 8,
            'delivery_charge' => 70,
            'is_active' => true,
        ]);

        // Add main product to cart
        $this->post(route('cart.add', $mainProduct), ['quantity' => 1])->assertRedirect();

        // Expired coupon rejected
        $this->postJson(route('cart.coupon.apply'), ['code' => 'OLD50'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // Valid coupon accepted
        $this->postJson(route('cart.coupon.apply'), ['code' => 'eid100'])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'code' => 'EID100',
                'discount' => 100,
                'total' => 900,
            ]);

        // Cart, Checkout, and Sidebar show discount & BD District select
        $this->get(route('cart.index'))->assertStatus(200)->assertSee('EID100')->assertSee('-৳100.00');
        $this->get(route('checkout.index'))->assertStatus(200)->assertSee('Sylhet')->assertSee('EID100');
        $this->get(route('checkout.sidebar'))->assertStatus(200)->assertSee('Chattogram')->assertSee('EID100');

        // Submit checkout with BD District = Sylhet
        $checkoutRes = $this->post(route('checkout.store'), [
            'name' => 'Mahmudul Hasan',
            'phone' => '01711223344',
            'city' => 'Sylhet',
            'address' => 'Zindabazar, Sylhet',
        ]);

        $order = Order::latest('id')->firstOrFail();
        $checkoutRes->assertRedirect(route('order.confirmation', $order->order_number));

        $this->assertSame('EID100', $order->coupon_code);
        $this->assertEquals(100.0, (float) $order->discount);
        $this->assertEquals(1000.0, (float) $order->subtotal);
        $this->assertEquals(900.0, (float) $order->total);
        $this->assertSame('Sylhet', $order->city);
        $this->assertSame(1, $coupon->fresh()->used_count);

        // Order Confirmation shows discount + One-Time Post-Order Upsell card
        $this->get(route('order.confirmation', $order->order_number))
            ->assertStatus(200)
            ->assertSee('EID100')
            ->assertSee('postOrderUpsellCard', false)
            ->assertSee('Pocket Mini Scent 5ml');

        // 1-Click Post-Order Upsell adds pocket scent with ৳0 extra shipping
        $this->post(route('order.add-upsell', $order->order_number), [
            'product_id' => $pocketUpsell->id,
        ])->assertRedirect(route('order.confirmation', $order->order_number))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals(1149.0, (float) $order->subtotal);
        $this->assertEquals(1049.0, (float) $order->total);
        $this->assertEquals(0.0, (float) $order->shipping);
        $this->assertSame(2, $order->items()->count());
        $this->assertSame(7, $pocketUpsell->fresh()->stock);

        // Admin Order Show displays Discount & WhatsApp Review Request button with #tab-reviews
        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertStatus(200)
            ->assertSee('Discount (EID100)')
            ->assertSee('Request Review on WhatsApp')
            ->assertSee('https://wa.me/8801711223344', false)
            ->assertSee(rawurlencode('#tab-reviews'), false);

        // Unauthorized session cannot tamper with another order via post-order upsell
        $this->flushSession();
        $this->post(route('order.add-upsell', $order->order_number), [
            'product_id' => $pocketUpsell->id,
        ])->assertStatus(403);
    }

    public function test_custom_combo_renders_visual_bottle_slots_bar(): void
    {
        Setting::updateOrCreate(['key' => 'custom_combo_enabled'], ['value' => '1']);
        Cache::flush();
        ComboBottleVariation::firstOrCreate(['name' => '6ml'], ['is_active' => true]);
        ComboPack::firstOrCreate(
            ['name' => 'Test 6ml 4 Pack'],
            ['bottle_size' => '6ml', 'item_count' => 4, 'price' => 599, 'is_active' => true]
        );
        ComboPerfume::firstOrCreate(
            ['name' => 'Test Amber Oud'],
            ['gender' => 'unisex', 'is_active' => true]
        );

        $this->get(route('custom-combo.index'))
            ->assertStatus(200)
            ->assertSee('comboSlotVisualWrap', false)
            ->assertSee('comboSlotVisualBar', false);
    }
}
