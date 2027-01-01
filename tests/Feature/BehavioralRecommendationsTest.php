<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\BehavioralRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BehavioralRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Product::query()->delete();
        Category::query()->delete();
    }

    public function test_tier1_behavioral_recommendations_personalize_home_shop_and_checkout_without_api_key(): void
    {
        $cat = Category::create(['name' => 'ML Test 6ml', 'slug' => 'ml-test-6ml', 'is_active' => true]);

        $menWoodyA = Product::create([
            'category_id' => $cat->id,
            'name' => 'Cedar Smoke Men 6ml',
            'perfume_name' => 'Cedar Smoke',
            'slug' => 'cedar-smoke-men-6ml',
            'gender' => 'male',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Woody, Spicy',
            'scent_notes' => 'Cedarwood, Bergamot, Black Pepper',
            'occasion' => 'Office, Evening',
            'price' => 199,
            'stock' => 20,
            'is_active' => true,
        ]);

        $menWoodyB = Product::create([
            'category_id' => $cat->id,
            'name' => 'Amber Spice Men 6ml',
            'perfume_name' => 'Amber Spice',
            'slug' => 'amber-spice-men-6ml',
            'gender' => 'male',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Woody, Spicy',
            'scent_notes' => 'Bergamot, Cedarwood, Amber',
            'occasion' => 'Evening',
            'price' => 210,
            'stock' => 20,
            'is_active' => true,
        ]);

        $womenFloral = Product::create([
            'category_id' => $cat->id,
            'name' => 'Rose Vanilla Women 6ml',
            'perfume_name' => 'Rose Vanilla',
            'slug' => 'rose-vanilla-women-6ml',
            'gender' => 'female',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Floral, Sweet',
            'scent_notes' => 'Rose, Jasmine, Vanilla',
            'occasion' => 'Daily',
            'price' => 199,
            'stock' => 20,
            'is_active' => true,
        ]);

        // Brand-new visitor without taste cookie sees NO empty ML strip on Home
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="mlRecommendedSection"', false);

        // Visitor who browsed Men's Woody/Spicy perfume gets personalized recommendations on Home & Shop
        $tasteCookie = json_encode([
            'v' => [[$menWoodyA->id, 4, time()]],
            'g' => ['male' => 5],
            'f' => ['woody' => 4, 'spicy' => 3],
            'n' => ['bergamot' => 3],
            's' => ['6ml' => 3],
            'p' => [199],
        ]);

        $this->withUnencryptedCookie(BehavioralRecommendationService::TASTE_COOKIE, $tasteCookie)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('id="mlRecommendedSection"', false)
            ->assertSee('Amber Spice Men 6ml');

        $this->withUnencryptedCookie(BehavioralRecommendationService::TASTE_COOKIE, $tasteCookie)
            ->get(route('shop'))
            ->assertOk()
            ->assertSee('id="mlRecommendedSection"', false)
            ->assertSee('Amber Spice Men 6ml');

        // Direct service check confirms Men's Woody/Spicy B outranks Women's Floral
        $req = \Illuminate\Http\Request::create('/shop', 'GET', [], [
            BehavioralRecommendationService::TASTE_COOKIE => $tasteCookie,
        ]);
        $recs = app(BehavioralRecommendationService::class)->recommendForVisitor($req, [$menWoodyA->id], 2, true);
        $this->assertGreaterThanOrEqual(1, $recs->count());
        $this->assertSame($menWoodyB->id, $recs->first()->id);

        // Checkout Sidebar Upsells recommend complementary Men's Woody B when Men's Woody A is in cart
        $upsells = app(BehavioralRecommendationService::class)->recommendCheckoutUpsells([
            ['type' => 'product', 'product' => $menWoodyA, 'name' => $menWoodyA->name],
        ], $req, 1);
        $this->assertCount(1, $upsells);
        $this->assertSame($menWoodyB->id, $upsells->first()->id);
        $this->assertNotSame($womenFloral->id, $upsells->first()->id);
    }

    public function test_gemini_embedding_api_error_never_affects_storefront_and_shows_admin_warning(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::updateOrCreate(['key' => 'gemini_api_key'], ['value' => 'AIzaSyTestFakeKey123']);
        Cache::forget('site_settings');

        $cat = Category::create(['name' => 'Embed Test 6ml', 'slug' => 'embed-test-6ml', 'is_active' => true]);
        $p1 = Product::create([
            'category_id' => $cat->id,
            'name' => 'Oud Royal 6ml',
            'perfume_name' => 'Oud Royal',
            'slug' => 'oud-royal-6ml',
            'gender' => 'unisex',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Oud, Woody',
            'scent_notes' => 'Oud, Saffron, Amber',
            'price' => 250,
            'stock' => 15,
            'is_active' => true,
        ]);
        $p2 = Product::create([
            'category_id' => $cat->id,
            'name' => 'Velvet Amber 6ml',
            'perfume_name' => 'Velvet Amber',
            'slug' => 'velvet-amber-6ml',
            'gender' => 'unisex',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Oud, Amber',
            'scent_notes' => 'Amber, Vanilla, Oud',
            'price' => 260,
            'stock' => 15,
            'is_active' => true,
        ]);

        // 1. Simulate Gemini API Quota/Rate-Limit Error (HTTP 429)
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Resource has been exhausted (quota exceeded).'],
            ], 429),
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.settings.ml.sync-embeddings'), ['batch_size' => 10])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('health.has_warning', true);

        // Admin Dashboard & AI Settings prominently display the API warning banner & sidebar sign!
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="adminGlobalMlApiWarning"', false)
            ->assertSee('AI Recommendation Embedding API Warning')
            ->assertSee('Resource has been exhausted')
            ->assertSee('Storefront visitors are NOT affected');

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'ai']))
            ->assertOk()
            ->assertSee('id="mlRecommendationPanel"', false)
            ->assertSee('Tier 2 API Warning (Tier 1 Fallback Active)');

        // Storefront visitors remain 100% UNAFFECTED (200 OK, zero errors, Tier 1 recommendations still render!)
        $tasteCookie = json_encode(['v' => [[$p1->id, 5, time()]], 'g' => ['unisex' => 3]]);
        $this->withUnencryptedCookie(BehavioralRecommendationService::TASTE_COOKIE, $tasteCookie)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('id="mlRecommendedSection"', false)
            ->assertSee('Velvet Amber 6ml')
            ->assertDontSee('Resource has been exhausted')
            ->assertDontSee('AI Recommendation Embedding API Warning');

        $this->get(route('product.show', $p1->slug))
            ->assertOk()
            ->assertSee('Velvet Amber 6ml')
            ->assertDontSee('Resource has been exhausted');

        // Admin can manually dismiss the warning badge/banner
        $this->actingAs($admin)
            ->post(route('admin.settings.ml.clear-warning'))
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('id="adminGlobalMlApiWarning"', false);
    }

    public function test_gemini_embedding_sync_auto_clears_warning_skips_unchanged_and_rebuilds_cooccurrence(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::updateOrCreate(['key' => 'gemini_api_key'], ['value' => 'AIzaSyTestFakeKey123']);
        Setting::updateOrCreate(['key' => 'ai_embedding_last_error'], ['value' => 'Previous temporary quota error']);
        Setting::updateOrCreate(['key' => 'ai_embedding_last_error_at'], ['value' => now()->subMinutes(5)->toIso8601String()]);
        Cache::forget('site_settings');

        $cat = Category::create(['name' => 'Embed Sync 6ml', 'slug' => 'embed-sync-6ml', 'is_active' => true]);
        $p1 = Product::create([
            'category_id' => $cat->id,
            'name' => 'Oud Royal 6ml',
            'perfume_name' => 'Oud Royal',
            'slug' => 'oud-royal-sync-6ml',
            'gender' => 'unisex',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Oud, Woody',
            'scent_notes' => 'Oud, Saffron, Amber',
            'price' => 250,
            'stock' => 15,
            'is_active' => true,
        ]);
        $p2 = Product::create([
            'category_id' => $cat->id,
            'name' => 'Velvet Amber 6ml',
            'perfume_name' => 'Velvet Amber',
            'slug' => 'velvet-amber-sync-6ml',
            'gender' => 'unisex',
            'bottle_size' => '6ml',
            'fragrance_family' => 'Oud, Amber',
            'scent_notes' => 'Amber, Vanilla, Oud',
            'price' => 260,
            'stock' => 15,
            'is_active' => true,
        ]);

        // Pre-existing warning banner is visible before sync
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="adminGlobalMlApiWarning"', false);

        // Simulate Gemini API returning valid 64-dim embeddings
        $vecA = array_fill(0, 64, 0.0);
        $vecA[0] = 0.8;
        $vecA[1] = 0.6;
        $vecB = array_fill(0, 64, 0.0);
        $vecB[0] = 0.78;
        $vecB[1] = 0.62;

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['embedding' => ['values' => $vecA]], 200)
                ->push(['embedding' => ['values' => $vecB]], 200),
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.settings.ml.sync-embeddings'), ['batch_size' => 10])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed', 2)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('health.has_warning', false)
            ->assertJsonPath('health.status', 'hybrid_active')
            ->assertJsonPath('health.coverage_percent', 100);

        $this->assertNotEmpty($p1->fresh()->embedding_vector);
        $this->assertNotEmpty($p2->fresh()->embedding_vector);

        // Warning banner is automatically cleared across Admin Panel once sync succeeds!
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('id="adminGlobalMlApiWarning"', false);

        // Re-running sync skips unchanged products (0 redundant API calls!)
        $this->actingAs($admin)
            ->postJson(route('admin.settings.ml.sync-embeddings'), ['batch_size' => 10])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed', 0);

        // Force Re-Embed All with batch_size=1 marks all stale while preserving vectors, so pass 2 (force=false) completes the rest
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['embedding' => ['values' => $vecA]], 200)
                ->push(['embedding' => ['values' => $vecB]], 200),
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.settings.ml.sync-embeddings'), ['batch_size' => 1, 'force' => true])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed', 1)
            ->assertJsonPath('remaining', 1);

        $this->actingAs($admin)
            ->postJson(route('admin.settings.ml.sync-embeddings'), ['batch_size' => 1, 'force' => false])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed', 1)
            ->assertJsonPath('remaining', 0);

        // Test Order & Custom Combo Co-Occurrence rebuild endpoint
        $order = Order::create([
            'order_number' => 'NWK-ML-TEST-1',
            'name' => 'Buyer One',
            'phone' => '01700001111',
            'address' => 'Dhaka',
            'subtotal' => 510,
            'shipping' => 0,
            'total' => 510,
            'status' => 'delivered',
            'payment_method' => 'cod',
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p1->id, 'product_name' => $p1->name, 'price' => 250, 'quantity' => 1]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p2->id, 'product_name' => $p2->name, 'price' => 260, 'quantity' => 1]);

        $this->actingAs($admin)
            ->postJson(route('admin.settings.ml.rebuild-cooccurrence'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('indexed_products', 2);

        $pair = app(BehavioralRecommendationService::class)->getPairSignals($p1->id, $p2->id);
        $this->assertTrue($pair['used_embedding']);
        $this->assertGreaterThan(30.0, $pair['embedding_bonus']);
        $this->assertGreaterThan(20.0, $pair['co_bonus']);
    }
}
