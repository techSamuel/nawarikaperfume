<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ComboBottleVariation;
use App\Models\ComboPerfume;
use App\Models\ComboPerfumeSticker;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\ProductFilterMetadataService;
use App\Services\ProductSimilarityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ShopFiltersComboAndChatBuyTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_backfill_populates_gender_notes_family_size_and_occasion_on_existing_products(): void
    {
        $cat15 = Category::firstOrCreate(['slug' => '15ml'], ['name' => '15ml', 'is_active' => true]);
        $catCombo = Category::firstOrCreate(['slug' => 'combos'], ['name' => 'Perfume Combos', 'is_active' => true]);

        $single = Product::create([
            'category_id' => $cat15->id,
            'name' => 'Dior Sauvage 15ml',
            'slug' => 'dior-sauvage-15ml-bf',
            'description' => 'Fresh spicy inspired perfume.',
            'price' => 349,
            'stock' => 25,
            'is_active' => true,
        ]);

        $combo = Product::create([
            'category_id' => $catCombo->id,
            'name' => 'Men Special Perfume Combo 30ml - Dior Sauvage & Hawas Fire',
            'slug' => 'men-special-combo-bf',
            'description' => 'Special combo for men.',
            'price' => 999,
            'stock' => 15,
            'is_active' => true,
        ]);

        $count = app(ProductFilterMetadataService::class)->backfillAllProducts(true);
        $this->assertGreaterThanOrEqual(2, $count);

        $single->refresh();
        $combo->refresh();

        $this->assertEquals('male', $single->gender);
        $this->assertEquals('15ml', $single->bottle_size);
        $this->assertStringContainsString('Bergamot', (string) $single->scent_notes);
        $this->assertNotEmpty($single->fragrance_family);
        $this->assertNotEmpty($single->occasion);

        $this->assertEquals('male', $combo->gender);
        $this->assertEquals('combo', $combo->bottle_size);
        $this->assertStringContainsString('Bergamot', (string) $combo->scent_notes);
        $this->assertStringContainsString('Cinnamon', (string) $combo->scent_notes);
        $this->assertStringContainsString('Gift & Combo', (string) $combo->occasion);
    }

    public function test_one_click_single_perfume_sync_respects_available_variation_stickers(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $var5 = ComboBottleVariation::where('name', '5ml')->firstOrFail();
        $var15 = ComboBottleVariation::where('name', '15ml')->firstOrFail();

        $perfume = ComboPerfume::create([
            'name' => 'Aventus Test Elixir',
            'gender' => 'male',
            'notes' => 'Pineapple, Birch, Musk, Bergamot',
            'is_active' => true,
            'sort_order' => 99,
        ]);

        // Upload real minimal PNG files to fake public disk for ONLY 5ml and 15ml
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('combos/generated/aventus-5ml.png', $tinyPng);
        Storage::disk('public')->put('combos/generated/aventus-15ml.png', $tinyPng);

        ComboPerfumeSticker::create([
            'combo_perfume_id' => $perfume->id,
            'combo_bottle_variation_id' => $var5->id,
            'sticker_image' => 'combos/generated/aventus-5ml.png',
            'generated_image' => 'combos/generated/aventus-5ml.png',
        ]);
        ComboPerfumeSticker::create([
            'combo_perfume_id' => $perfume->id,
            'combo_bottle_variation_id' => $var15->id,
            'sticker_image' => 'combos/generated/aventus-15ml.png',
            'generated_image' => 'combos/generated/aventus-15ml.png',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.custom-combos.perfumes.sync-products', $perfume))
            ->assertRedirect(route('admin.custom-combos.index'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '5ml') && str_contains($msg, '15ml'));

        // Created ONLY for 5ml and 15ml (not 6ml or 30ml since stickers were only uploaded for 5ml & 15ml)
        $p5 = Product::where('slug', 'aventus-test-elixir-5ml')->first();
        $p15 = Product::where('slug', 'aventus-test-elixir-15ml')->first();
        $p30 = Product::where('slug', 'aventus-test-elixir-30ml')->first();

        $this->assertNotNull($p5);
        $this->assertNotNull($p15);
        $this->assertNull($p30);
        $this->assertSame('Aventus Test Elixir Inspired Perfume for Men – 5ml', $p5->name);
        $this->assertEquals('male', $p5->gender);
        $this->assertEquals('5ml', $p5->bottle_size);
        $this->assertStringContainsString('Pineapple', (string) $p5->scent_notes);
        $this->assertNotEmpty($p5->image);
        $this->assertNotEmpty($p15->image);
    }

    public function test_download_custom_combo_images_returns_zip_with_perfume_name_and_ml_filenames(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $var5 = ComboBottleVariation::where('name', '5ml')->firstOrFail();
        $var30 = ComboBottleVariation::where('name', '30ml')->firstOrFail();

        $perfume = ComboPerfume::create([
            'name' => 'Royal Oud Signature',
            'gender' => 'unisex',
            'notes' => 'Oud, Saffron, Amber',
            'is_active' => true,
            'sort_order' => 101,
        ]);

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('combos/generated/royal-5ml.png', $tinyPng);
        Storage::disk('public')->put('combos/generated/royal-30ml.png', $tinyPng);

        ComboPerfumeSticker::create([
            'combo_perfume_id' => $perfume->id,
            'combo_bottle_variation_id' => $var5->id,
            'sticker_image' => 'combos/generated/royal-5ml.png',
            'generated_image' => 'combos/generated/royal-5ml.png',
        ]);
        ComboPerfumeSticker::create([
            'combo_perfume_id' => $perfume->id,
            'combo_bottle_variation_id' => $var30->id,
            'sticker_image' => 'combos/generated/royal-30ml.png',
            'generated_image' => 'combos/generated/royal-30ml.png',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.custom-combos.perfumes.download-images', $perfume));

        $response->assertStatus(200);
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('content-type'));

        $file = $response->getFile();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file->getPathname()) === true);

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $this->assertContains('Royal-Oud-Signature-5ml.png', $entries);
        $this->assertContains('Royal-Oud-Signature-30ml.png', $entries);
    }

    public function test_shop_filters_by_gender_note_family_size_occasion_price_and_live_search(): void
    {
        $cat = Category::firstOrCreate(['slug' => '15ml'], ['name' => '15ml', 'is_active' => true]);

        $maleFresh = Product::create([
            'category_id' => $cat->id,
            'name' => 'Ocean Breeze 15ml',
            'slug' => 'ocean-breeze-15ml-flt',
            'price' => 349,
            'sale_price' => 299,
            'stock' => 20,
            'is_active' => true,
            'gender' => 'male',
            'bottle_size' => '15ml',
            'scent_notes' => 'Marine Notes, Bergamot, Mint',
            'fragrance_family' => 'Aquatic & Marine, Fresh & Citrus',
            'occasion' => 'Daily & Office, Summer & Fresh',
        ]);

        $femaleFloral = Product::create([
            'category_id' => $cat->id,
            'name' => 'Velvet Rose Bloom 30ml',
            'slug' => 'velvet-rose-bloom-30ml-flt',
            'price' => 650,
            'stock' => 20,
            'is_active' => true,
            'gender' => 'female',
            'bottle_size' => '30ml',
            'scent_notes' => 'Rose, Jasmine, Vanilla',
            'fragrance_family' => 'Floral, Sweet & Gourmand',
            'occasion' => 'Date Night & Evening',
        ]);

        $this->get(route('shop', ['gender' => 'female', 'note' => 'Jasmine', 'size' => '30ml']))
            ->assertStatus(200)
            ->assertSee($femaleFloral->name)
            ->assertDontSee($maleFresh->name);

        $this->get(route('shop', ['family' => 'Aquatic & Marine', 'on_sale' => '1', 'max_price' => 350]))
            ->assertStatus(200)
            ->assertSee($maleFresh->name)
            ->assertDontSee($femaleFloral->name);

        $this->getJson(route('api.products.search', ['q' => 'Jasmine']))
            ->assertStatus(200)
            ->assertJsonFragment(['slug' => $femaleFloral->slug]);
    }

    public function test_similar_products_engine_ranks_matching_gender_and_notes_first(): void
    {
        $cat15 = Category::firstOrCreate(['slug' => '15ml'], ['name' => '15ml', 'is_active' => true]);
        $cat30 = Category::firstOrCreate(['slug' => '30ml'], ['name' => '30ml', 'is_active' => true]);

        $target = Product::create([
            'category_id' => $cat15->id,
            'name' => 'Nordic Cedar 15ml',
            'slug' => 'nordic-cedar-15ml-sim',
            'price' => 349,
            'stock' => 20,
            'is_active' => true,
            'gender' => 'male',
            'bottle_size' => '15ml',
            'scent_notes' => 'Bergamot, Cedarwood, Ambroxan, Lavender',
            'fragrance_family' => 'Woody, Fresh & Citrus',
            'occasion' => 'Daily & Office',
        ]);

        $closeMatch = Product::create([
            'category_id' => $cat30->id,
            'name' => 'Alpine Woods 30ml',
            'slug' => 'alpine-woods-30ml-sim',
            'price' => 420,
            'stock' => 20,
            'is_active' => true,
            'gender' => 'male',
            'bottle_size' => '30ml',
            'scent_notes' => 'Calabrian Bergamot, Cedarwood, Lavender',
            'fragrance_family' => 'Woody, Fresh & Citrus',
            'occasion' => 'Daily & Office',
        ]);

        $oppositeUnrelated = Product::create([
            'category_id' => $cat15->id,
            'name' => 'Pink Sugar Candy 15ml',
            'slug' => 'pink-sugar-candy-15ml-sim',
            'price' => 349,
            'stock' => 20,
            'is_active' => true,
            'gender' => 'female',
            'bottle_size' => '15ml',
            'scent_notes' => 'Strawberry, Whipped Cream, Coconut',
            'fragrance_family' => 'Sweet & Gourmand, Fruity',
            'occasion' => 'Winter & Warm',
        ]);

        $similar = app(ProductSimilarityService::class)->getSimilarProducts($target, 4);
        $closeIdx = $similar->search(fn ($p) => $p->id === $closeMatch->id);
        $oppIdx = $similar->search(fn ($p) => $p->id === $oppositeUnrelated->id);

        $this->assertNotFalse($closeIdx);
        $this->assertTrue($oppIdx === false || $closeIdx < $oppIdx);
        $this->assertNotEmpty($similar->get($closeIdx)->similarity_reason);

        $this->get(route('product.show', $target->slug))
            ->assertStatus(200)
            ->assertSee("Similar Perfumes You'll Love", false)
            ->assertSee($closeMatch->name);
    }

    public function test_buy_via_whatsapp_and_messenger_buttons_follow_admin_on_off_toggles(): void
    {
        $cat = Category::firstOrCreate(['slug' => '15ml'], ['name' => '15ml', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Saffron Gold 15ml',
            'slug' => 'saffron-gold-15ml-chat',
            'price' => 349,
            'stock' => 10,
            'is_active' => true,
        ]);

        Setting::updateOrCreate(['key' => 'whatsapp_number'], ['value' => '01712345678']);
        Setting::updateOrCreate(['key' => 'messenger_username'], ['value' => 'nawarikastore']);
        Setting::updateOrCreate(['key' => 'buy_via_whatsapp_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'buy_via_messenger_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'buy_via_whatsapp_label'], ['value' => 'Order on WhatsApp']);
        Setting::updateOrCreate(['key' => 'buy_via_messenger_label'], ['value' => 'Order on Messenger']);
        Cache::forget('site_settings');

        $this->get(route('product.show', $product->slug))
            ->assertStatus(200)
            ->assertSee('Order on WhatsApp')
            ->assertSee('Order on Messenger')
            ->assertSee('https://wa.me/8801712345678', false)
            ->assertSee('https://m.me/nawarikastore', false);

        $this->get(route('custom-combo.index'))
            ->assertStatus(200)
            ->assertSee('Order on WhatsApp')
            ->assertSee('Order on Messenger')
            ->assertSee('comboPerfumeLiveSearch');

        // Turn both OFF
        Setting::updateOrCreate(['key' => 'buy_via_whatsapp_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'buy_via_messenger_enabled'], ['value' => '0']);
        Cache::forget('site_settings');

        $this->get(route('product.show', $product->slug))
            ->assertStatus(200)
            ->assertDontSee('btnBuyViaWhatsapp')
            ->assertDontSee('btnBuyViaMessenger');
    }

    public function test_shop_page_renders_mobile_load_more_and_preserves_desktop_pagination(): void
    {
        $cat = Category::firstOrCreate(['slug' => 'mobile-load-more-cat'], ['name' => 'Mobile Test Cat', 'is_active' => true]);
        for ($i = 1; $i <= 15; $i++) {
            Product::create([
                'category_id' => $cat->id,
                'name' => "Scroll Scent #{$i}",
                'slug' => "scroll-scent-{$i}",
                'price' => 299,
                'stock' => 10,
                'is_active' => true,
            ]);
        }

        $page1 = $this->get(route('shop', ['category' => 'mobile-load-more-cat']));
        $page1->assertOk();
        $page1->assertSee('shop-desktop-pagination', false);
        $page1->assertSee('id="shopMobileLoadMore"', false);
        $page1->assertSee('id="shopLoadMoreBtn"', false);
        $page1->assertSee('id="shopInfiniteSentinel"', false);
        $page1->assertSee('Load More Products');
        $page1->assertSee('Showing 12 of 15');
        $page1->assertSee('page=2', false);

        // Page 2 live load-more request returns remaining 3 items with empty next-url and end state
        $page2 = $this->get(route('shop', ['category' => 'mobile-load-more-cat', 'page' => 2, 'live' => 1]));
        $page2->assertOk();
        $page2->assertSee('data-next-url=""', false);
        $page2->assertSee('All products loaded');

        // Bangla locale renders localized mobile Load More label
        $page1Bn = $this->withSession(['app_locale' => 'bn'])
            ->get(route('shop', ['category' => 'mobile-load-more-cat']));
        $page1Bn->assertOk();
        $page1Bn->assertSee('আরও প্রোডাক্ট দেখুন');
    }
}
