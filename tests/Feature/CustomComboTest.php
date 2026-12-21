<?php

namespace Tests\Feature;

use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\ComboPerfumeSticker;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomComboTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_customize_packs_perfumes_and_changeable_default_image(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        // Update section settings and upload a custom default perfume image
        $defaultImg = UploadedFile::fake()->image('default-bottle.png', 400, 400);
        $this->actingAs($admin)->post(route('admin.custom-combos.settings'), [
            'custom_combo_enabled' => '1',
            'custom_combo_section_title' => 'Build Your Own Box',
            'custom_combo_section_subtitle' => 'Pick your favourites',
            'default_perfume_image' => $defaultImg,
        ])->assertRedirect(route('admin.custom-combos.index'));

        $storedDefault = Setting::get('custom_combo_default_perfume_image');
        $this->assertNotEmpty($storedDefault);
        Storage::disk('public')->assertExists($storedDefault);

        // Create a custom combo pack (e.g. 8 pcs 6ml) with custom price and delivery charge
        $packImg = UploadedFile::fake()->image('pack-8x6.jpg', 500, 500);
        $this->actingAs($admin)->post(route('admin.custom-combos.packs.store'), [
            'name' => 'VIP 8 Pcs 6ml Box',
            'bottle_size' => '6ml',
            'item_count' => 8,
            'price' => 1050,
            'original_price' => 1500,
            'delivery_charge' => 70,
            'badge_text' => 'Custom Deal',
            'is_active' => '1',
            'image' => $packImg,
        ])->assertRedirect(route('admin.custom-combos.index'));

        $pack = ComboPack::where('name', 'VIP 8 Pcs 6ml Box')->first();
        $this->assertNotNull($pack);
        $this->assertEquals(8, $pack->item_count);
        $this->assertEquals('6ml', $pack->bottle_size);
        $this->assertEquals(1050.0, (float) $pack->price);
        $this->assertEquals(70.0, (float) $pack->delivery_charge);
        Storage::disk('public')->assertExists($pack->image);

        // Update pack price and delivery charge
        $this->actingAs($admin)->put(route('admin.custom-combos.packs.update', $pack), [
            'name' => 'VIP 8 Pcs 6ml Box',
            'bottle_size' => '6ml',
            'item_count' => 8,
            'price' => 980,
            'delivery_charge' => 0,
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $pack->refresh();
        $this->assertEquals(980.0, (float) $pack->price);
        $this->assertEquals(0.0, (float) $pack->delivery_charge);

        // Add bottle variation with image (e.g. 50ml) & update seeded 6ml variation with image
        $varImg50 = UploadedFile::fake()->image('50ml-bottle.png', 400, 400);
        $this->actingAs($admin)->post(route('admin.custom-combos.variations.store'), [
            'name' => '50ml',
            'description' => 'Luxury 50ml bottle',
            'image' => $varImg50,
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $var50 = ComboBottleVariation::where('name', '50ml')->first();
        $this->assertNotNull($var50);
        $this->assertNotNull($var50->image);
        Storage::disk('public')->assertExists($var50->image);

        // Add perfume WITH custom image and gender = male
        $perfumeImg = UploadedFile::fake()->image('sauvage.jpg', 400, 400);
        $this->actingAs($admin)->post(route('admin.custom-combos.perfumes.store'), [
            'name' => 'Custom Sauvage Reserve',
            'gender' => 'male',
            'notes' => 'Bergamot, Ambroxan',
            'image' => $perfumeImg,
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        // Add multiple female perfumes WITHOUT images (falls back to default/variation image)
        $this->actingAs($admin)->post(route('admin.custom-combos.perfumes.store'), [
            'name' => "Custom Rose Velvet\nCustom Jasmine Silk",
            'gender' => 'female',
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $sauvage = ComboPerfume::where('name', 'Custom Sauvage Reserve')->first();
        $missDior = ComboPerfume::where('name', 'Custom Rose Velvet')->first();
        $coco = ComboPerfume::where('name', 'Custom Jasmine Silk')->first();

        $this->assertEquals('male', $sauvage->gender);
        $this->assertEquals('female', $missDior->gender);
        $this->assertEquals('female', $coco->gender);
        $this->assertNotNull($sauvage->image);
        $this->assertNull($missDior->image);
        $this->assertNull($coco->image);
        $this->assertStringContainsString($storedDefault, $missDior->getImageUrl($storedDefault));
    }

    public function test_seeded_perfume_collection_contains_30_perfumes_with_notes(): void
    {
        $this->assertEquals(30, ComboPerfume::count());
        $this->assertEquals(14, ComboPerfume::where('gender', 'male')->count());
        $this->assertEquals(4, ComboPerfume::where('gender', 'unisex')->count());
        $this->assertEquals(12, ComboPerfume::where('gender', 'female')->count());
        $this->assertEquals(0, ComboPerfume::whereNull('notes')->orWhere('notes', '')->count());
        $this->assertDatabaseHas('combo_perfumes', ['name' => 'Bleu de Chanel', 'gender' => 'male']);
        $this->assertDatabaseHas('combo_perfumes', ['name' => 'Lataffa Khamrah', 'gender' => 'unisex']);
        $this->assertDatabaseHas('combo_perfumes', ['name' => 'Gucci Flora Gorgeous Gardenia', 'gender' => 'female']);
        $this->assertDatabaseHas('combo_perfumes', ['name' => 'Vampire Blood', 'gender' => 'female']);
    }

    public function test_home_page_renders_custom_combo_feature_section_and_checkout_supports_combo(): void
    {
        Storage::fake('public');

        Setting::updateOrCreate(['key' => 'custom_combo_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'custom_combo_section_title'], ['value' => 'Customise Your Perfume Combo']);
        Setting::updateOrCreate(['key' => 'custom_combo_default_perfume_image'], ['value' => 'combos/defaults/fallback.png']);
        Cache::forget('site_settings');

        // Use seeded/custom 4 pcs 15ml pack with custom delivery charge = 80
        $pack = ComboPack::create([
            'name' => '4 Pcs 15ml Signature Pack',
            'bottle_size' => '15ml',
            'item_count' => 4,
            'price' => 1199,
            'delivery_charge' => 80,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $var15 = ComboBottleVariation::where('name', '15ml')->first();
        if ($var15) {
            $var15->update(['image' => 'combos/variations/15ml-bottle.png']);
        }

        $p1 = ComboPerfume::create(['name' => 'Oud Wood', 'gender' => 'male', 'sort_order' => 1, 'is_active' => true]);
        $p2 = ComboPerfume::create(['name' => 'Amber Night', 'gender' => 'female', 'image' => 'combos/perfumes/amber.jpg', 'sort_order' => 2, 'is_active' => true]);

        $homeRes = $this->get(route('home'));
        $homeRes->assertStatus(200);
        $homeRes->assertSee(route('custom-combo.index'));
        $homeRes->assertDontSee('id="custom-combo-builder"', false);

        $comboRes = $this->get(route('custom-combo.index'));
        $comboRes->assertStatus(200);
        $comboRes->assertSee('Customise Your Perfume Combo');
        $comboRes->assertSee('4 Pcs 15ml Signature Pack');
        $comboRes->assertSee('Oud Wood');
        $comboRes->assertSee('Amber Night');
        $comboRes->assertSee('combos/variations/15ml-bottle.png');
        $comboRes->assertSee('combos/perfumes/amber.jpg');
        $comboRes->assertSee('♂ Male', false);
        $comboRes->assertSee('♀ Female', false);
        $comboRes->assertSee('data-gender="male"', false);
        $comboRes->assertSee('data-gender="female"', false);

        // Reject incomplete selection (3 out of 4)
        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack->id,
            'perfumes' => [$p1->id => 2, $p2->id => 1],
        ])->assertStatus(422);

        // Add valid 4-piece combo (2x Oud Wood + 2x Amber Night)
        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack->id,
            'perfumes' => [$p1->id => 2, $p2->id => 2],
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'product' => [
                'name' => '4 Pcs 15ml Signature Pack',
                'price' => 1199,
            ],
        ]);

        // Cart, sidebar, and checkout pages display the combo & chosen scents
        $this->get(route('cart.index'))
            ->assertStatus(200)
            ->assertSee('4 Pcs 15ml Signature Pack')
            ->assertSee('Oud Wood (x2), Amber Night (x2)')
            ->assertSee('1,199.00');

        $this->get(route('checkout.sidebar'))
            ->assertStatus(200)
            ->assertSee('4 Pcs 15ml Signature Pack')
            ->assertSee('Oud Wood (x2), Amber Night (x2)');

        // Place order and verify persisted OrderItem & custom delivery charge
        $this->post(route('checkout.store'), [
            'name' => 'Test Buyer',
            'phone' => '01884031111',
            'address' => 'Dhaka, Bangladesh',
        ])->assertRedirect();

        $order = Order::with('items')->latest()->first();
        $this->assertNotNull($order);
        $this->assertEquals(1199.0, (float) $order->subtotal);
        $this->assertEquals(80.0, (float) $order->shipping);
        $this->assertEquals(1279.0, (float) $order->total);
        $this->assertCount(1, $order->items);
        $this->assertNull($order->items[0]->product_id);
        $this->assertEquals('4 Pcs 15ml Signature Pack (Oud Wood (x2), Amber Night (x2))', $order->items[0]->product_name);
    }

    private function makeFakeBottleWithBlackLabel(string $filename = 'bottle.png'): UploadedFile
    {
        $w = 300;
        $h = 400;
        $img = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 10, 10, 10);
        imagefilledrectangle($img, 0, 0, $w, $h, $white);
        // Black cap near top (should be skipped by lower-body label detector)
        imagefilledrectangle($img, 100, 35, 200, 115, $black);
        // Black label area on bottle body (x=75..225 [25%..75%], y=180..340 [45%..85%])
        imagefilledrectangle($img, 75, 180, 225, 340, $black);

        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('bottle_', true) . '.png';
        imagepng($img, $tmp);
        imagedestroy($img);

        return new UploadedFile($tmp, $filename, 'image/png', null, true);
    }

    private function makeColoredSticker(int $r, int $g, int $b, string $filename = 'sticker.png', int $w = 240, int $h = 300): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        $color = imagecolorallocate($img, $r, $g, $b);
        imagefilledrectangle($img, 0, 0, $w, $h, $color);

        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sticker_', true) . '.png';
        imagepng($img, $tmp);
        imagedestroy($img);

        return new UploadedFile($tmp, $filename, 'image/png', null, true);
    }

    public function test_auto_detects_black_label_and_composites_separate_stickers_per_variation(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $var6 = ComboBottleVariation::where('name', '6ml')->firstOrFail();
        $var15 = ComboBottleVariation::where('name', '15ml')->firstOrFail();

        // Upload 6ml & 15ml base bottles with black label boxes
        $this->actingAs($admin)->put(route('admin.custom-combos.variations.update', $var6), [
            'name' => '6ml',
            'image' => $this->makeFakeBottleWithBlackLabel('6ml-bottle.png'),
            'auto_detect' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $this->actingAs($admin)->put(route('admin.custom-combos.variations.update', $var15), [
            'name' => '15ml',
            'image' => $this->makeFakeBottleWithBlackLabel('15ml-bottle.png'),
            'auto_detect' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $var6->refresh();
        $var15->refresh();

        $this->assertNotNull($var6->label_x);
        $this->assertEqualsWithDelta(25.0, (float) $var6->label_x, 3.0);
        $this->assertEqualsWithDelta(45.0, (float) $var6->label_y, 3.0);
        $this->assertEqualsWithDelta(50.0, (float) $var6->label_w, 4.0);
        $this->assertEqualsWithDelta(40.0, (float) $var6->label_h, 4.0);

        // Attach separate red (6ml) and wide landscape blue (15ml) stickers to a perfume
        $perfume = ComboPerfume::firstOrFail();
        $this->actingAs($admin)->put(route('admin.custom-combos.perfumes.update', $perfume), [
            'name' => $perfume->name,
            'gender' => $perfume->gender,
            'is_active' => '1',
            'variation_stickers' => [
                $var6->id => $this->makeColoredSticker(220, 30, 30, '6ml-sticker.png', 200, 300),
                $var15->id => $this->makeColoredSticker(30, 80, 230, '15ml-sticker.png', 600, 260),
            ],
        ])->assertRedirect(route('admin.custom-combos.index'));

        $sticker6 = ComboPerfumeSticker::where('combo_perfume_id', $perfume->id)
            ->where('combo_bottle_variation_id', $var6->id)
            ->first();
        $sticker15 = ComboPerfumeSticker::where('combo_perfume_id', $perfume->id)
            ->where('combo_bottle_variation_id', $var15->id)
            ->first();

        $this->assertNotNull($sticker6?->generated_image);
        $this->assertNotNull($sticker15?->generated_image);
        Storage::disk('public')->assertExists($sticker6->generated_image);
        Storage::disk('public')->assertExists($sticker15->generated_image);

        // Verify the sticker pixel actually replaced the black label center on the generated 6ml bottle
        $genAbs = Storage::disk('public')->path($sticker6->generated_image);
        $genImg = imagecreatefromstring(file_get_contents($genAbs));
        $centerRgb = imagecolorat($genImg, 150, 260);
        $r = ($centerRgb >> 16) & 0xFF;
        $g = ($centerRgb >> 8) & 0xFF;
        $b = $centerRgb & 0xFF;
        imagedestroy($genImg);
        $this->assertGreaterThan(180, $r);
        $this->assertLessThan(70, $g);
        $this->assertLessThan(70, $b);

        // Dedicated custom combo page renders generated_image mockups in custom combo section JS map
        $this->get(route('custom-combo.index'))
            ->assertStatus(200)
            ->assertSee(str_replace('/', '\\/', $sticker6->generated_image), false);

        // Updating variation coordinates regenerates existing bottle mockup with a new file
        $oldGenerated6 = $sticker6->generated_image;
        $this->actingAs($admin)->put(route('admin.custom-combos.variations.update', $var6), [
            'name' => '6ml',
            'label_x' => 26,
            'label_y' => 46,
            'label_w' => 48,
            'label_h' => 38,
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $sticker6->refresh();
        $this->assertNotEquals($oldGenerated6, $sticker6->generated_image);
        Storage::disk('public')->assertMissing($oldGenerated6);
        Storage::disk('public')->assertExists($sticker6->generated_image);
    }

    public function test_regular_product_bottle_mockup_is_off_by_default_and_works_when_enabled(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();
        $category = Category::create([
            'name' => 'Single Bottles',
            'slug' => 'single-bottles',
            'is_active' => true,
        ]);

        // Off by default: create page does not render the Bottle + Sticker Auto-Generator box
        $this->assertEquals('0', Setting::get('regular_product_bottle_mockup_enabled', '0'));
        $this->actingAs($admin)->get(route('admin.products.create'))
            ->assertStatus(200)
            ->assertDontSee('Bottle + Sticker Auto-Generator');

        // Enable regular product bottle mockup via Custom Combos settings
        $this->actingAs($admin)->post(route('admin.custom-combos.settings'), [
            'custom_combo_enabled' => '1',
            'regular_product_bottle_mockup_enabled' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $this->assertEquals('1', Setting::get('regular_product_bottle_mockup_enabled'));
        $this->actingAs($admin)->get(route('admin.products.create'))
            ->assertStatus(200)
            ->assertSee('Bottle + Sticker Auto-Generator');

        // Create a regular product using a custom base bottle + sticker (no separate main image upload)
        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Sauvage Regular 30ml',
            'category_id' => $category->id,
            'price' => 650,
            'stock' => 25,
            'is_active' => '1',
            'mockup_base_bottle' => $this->makeFakeBottleWithBlackLabel('reg-bottle.png'),
            'mockup_sticker_image' => $this->makeColoredSticker(20, 160, 80, 'reg-sticker.png'),
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Sauvage Regular 30ml')->first();
        $this->assertNotNull($product);
        $this->assertNotEmpty($product->image);
        Storage::disk('public')->assertExists($product->image);
    }

    public function test_every_product_page_displays_visible_custom_combo_button(): void
    {
        $category = Category::create([
            'name' => 'Signature Fragrances',
            'slug' => 'signature-fragrances',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Oud Noir Intense',
            'slug' => 'oud-noir-intense',
            'price' => 1450,
            'stock' => 12,
            'is_active' => true,
        ]);

        Setting::updateOrCreate(['key' => 'custom_combo_enabled'], ['value' => '1']);
        Cache::forget('site_settings');

        $this->get(route('product.show', $product->slug))
            ->assertStatus(200)
            ->assertSee('btn-custom-combo-cta', false)
            ->assertSee(route('custom-combo.index'));

        // Hidden when custom combo is disabled
        Setting::updateOrCreate(['key' => 'custom_combo_enabled'], ['value' => '0']);
        Cache::forget('site_settings');

        $this->get(route('product.show', $product->slug))
            ->assertStatus(200)
            ->assertDontSee('btn-custom-combo-cta', false);
    }

    public function test_migration_creates_all_120_single_perfume_products_with_prices_and_delivery(): void
    {
        $this->assertEquals(120, Product::count());

        $bleu5 = Product::where('slug', 'bleu-de-chanel-5ml')->first();
        $bleu6 = Product::where('slug', 'bleu-de-chanel-6ml')->first();
        $bleu15 = Product::where('slug', 'bleu-de-chanel-15ml')->first();
        $bleu30 = Product::where('slug', 'bleu-de-chanel-30ml')->first();

        $this->assertNotNull($bleu5);
        $this->assertNotNull($bleu6);
        $this->assertNotNull($bleu15);
        $this->assertNotNull($bleu30);

        $this->assertEquals(149.0, (float) $bleu5->price);
        $this->assertEquals(199.0, (float) $bleu6->price);
        $this->assertEquals(349.0, (float) $bleu15->price);
        $this->assertEquals(499.0, (float) $bleu30->price);
        $this->assertEquals(70.0, (float) $bleu5->delivery_charge);
        $this->assertEquals(70.0, (float) $bleu6->delivery_charge);
        $this->assertEquals(70.0, (float) $bleu15->delivery_charge);
        $this->assertEquals(70.0, (float) $bleu30->delivery_charge);

        // Duplicate perfume names across genders are disambiguated
        $this->assertDatabaseHas('products', ['slug' => 'vampire-blood-unisex-5ml', 'price' => 149]);
        $this->assertDatabaseHas('products', ['slug' => 'vampire-blood-unisex-6ml', 'price' => 199]);
        $this->assertDatabaseHas('products', ['slug' => 'vampire-blood-female-6ml', 'price' => 199]);

        // Verify each bottle size is assigned to its own size category
        $this->assertEquals('5ml', $bleu5->category->slug);
        $this->assertEquals('6ml', $bleu6->category->slug);
        $this->assertEquals('15ml', $bleu15->category->slug);
        $this->assertEquals('30ml', $bleu30->category->slug);
        $this->assertEquals(30, Product::whereHas('category', fn ($q) => $q->where('slug', '5ml'))->count());
        $this->assertEquals(30, Product::whereHas('category', fn ($q) => $q->where('slug', '6ml'))->count());
        $this->assertEquals(30, Product::whereHas('category', fn ($q) => $q->where('slug', '15ml'))->count());
        $this->assertEquals(30, Product::whereHas('category', fn ($q) => $q->where('slug', '30ml'))->count());

        // Verify SEO titles and detailed Bangla descriptions are populated
        $this->assertStringContainsString('Bleu de Chanel Inspired Perfume for Men', $bleu5->name);
        $this->assertStringContainsString('5ml', $bleu5->name);
        $this->assertStringContainsString('ঘ্রাণের নোটস (Fragrance Notes):', $bleu5->description);
        $this->assertStringContainsString('৫০–৭০ স্প্রে', $bleu5->description);
        $this->assertStringContainsString('ক্যাশ অন ডেলিভারি', $bleu5->description);
        $this->assertStringContainsString('ঘ্রাণের নোটস (Fragrance Notes):', $bleu5->description_bn);
        $this->assertStringContainsString('কেন কিনবেন:', $bleu6->description);
        $this->assertStringContainsString('ব্যবহারবিধি:', $bleu6->description);
        $this->assertNotEmpty($bleu6->name_bn);
        $this->assertNotEmpty($bleu6->description_bn);
        $this->assertStringContainsString('এক নজরে:', $bleu6->description_bn);
    }

    public function test_sync_single_products_and_sticker_updates_use_bottle_sticker_images(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $var6 = ComboBottleVariation::where('name', '6ml')->firstOrFail();
        $var15 = ComboBottleVariation::where('name', '15ml')->firstOrFail();
        $var30 = ComboBottleVariation::where('name', '30ml')->firstOrFail();

        // Upload base bottle images with black sticker boxes
        foreach ([$var6, $var15, $var30] as $var) {
            $this->actingAs($admin)->put(route('admin.custom-combos.variations.update', $var), [
                'name' => $var->name,
                'image' => $this->makeFakeBottleWithBlackLabel($var->name . '-bottle.png'),
                'auto_detect' => '1',
                'is_active' => '1',
            ])->assertRedirect(route('admin.custom-combos.index'));
        }

        // Upload stickers for Bleu de Chanel (uploading auto-updates matching existing single products too)
        $bleu = ComboPerfume::where('name', 'Bleu de Chanel')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.custom-combos.perfumes.update', $bleu), [
            'name' => $bleu->name,
            'gender' => $bleu->gender,
            'is_active' => '1',
            'variation_stickers' => [
                $var6->id => $this->makeColoredSticker(15, 75, 220, 'bleu-6ml.png'),
                $var15->id => $this->makeColoredSticker(25, 95, 235, 'bleu-15ml.png'),
                $var30->id => $this->makeColoredSticker(35, 115, 245, 'bleu-30ml.png'),
            ],
        ])->assertRedirect(route('admin.custom-combos.index'));

        $bleu6 = Product::where('slug', 'bleu-de-chanel-6ml')->firstOrFail();
        $bleu15 = Product::where('slug', 'bleu-de-chanel-15ml')->firstOrFail();
        $bleu30 = Product::where('slug', 'bleu-de-chanel-30ml')->firstOrFail();

        $this->assertNotEmpty($bleu6->image);
        $this->assertNotEmpty($bleu15->image);
        $this->assertNotEmpty($bleu30->image);
        Storage::disk('public')->assertExists($bleu6->image);
        Storage::disk('public')->assertExists($bleu15->image);
        Storage::disk('public')->assertExists($bleu30->image);

        // Also test the explicit Sync Single Products button endpoint with custom prices
        $this->actingAs($admin)->post(route('admin.custom-combos.sync-single-products'), [
            'price_5ml' => 149,
            'price_6ml' => 199,
            'price_15ml' => 349,
            'price_30ml' => 499,
            'delivery_charge' => 70,
            'stock' => 100,
        ])->assertRedirect(route('admin.custom-combos.index'));

        $sauvage30 = Product::where('slug', 'dior-sauvage-30ml')->firstOrFail();
        $this->assertNotEmpty($sauvage30->image); // Gets 30ml bottle variation fallback image at minimum
        Storage::disk('public')->assertExists($sauvage30->image);
    }

    public function test_5ml_variation_and_12_pcs_combo_pack_support_sticker_compositing(): void
    {
        $var5 = ComboBottleVariation::where('name', '5ml')->first();
        $pack5 = ComboPack::where('bottle_size', '5ml')->where('item_count', 12)->first();

        $this->assertNotNull($var5);
        $this->assertTrue((bool) $var5->is_active);
        $this->assertEquals('combos/variations/5ml-base-bottle.jpg', $var5->image);
        $this->assertNotNull($var5->label_x);
        $this->assertNotNull($var5->label_y);
        $this->assertNotNull($var5->label_w);
        $this->assertNotNull($var5->label_h);

        $this->assertNotNull($pack5);
        $this->assertEquals('12 Pcs 5ml Custom Combo', $pack5->name);
        $this->assertEquals(12, $pack5->item_count);
        $this->assertEquals(1050.0, (float) $pack5->price);

        $srk = ComboPerfume::where('name', 'SRK')->firstOrFail();
        $srkSticker = ComboPerfumeSticker::where('combo_perfume_id', $srk->id)
            ->where('combo_bottle_variation_id', $var5->id)
            ->first();
        $this->assertNotNull($srkSticker);
        $this->assertEquals('combos/stickers/5ml-srk-sample.png', $srkSticker->sticker_image);
        $this->assertEquals('combos/generated/5ml-srk-sample.jpg', $srkSticker->generated_image);

        // /custom-combo page shows 5ml variation and 12 Pcs 5ml combo pack at ৳1,050
        $this->get(route('custom-combo.index'))
            ->assertStatus(200)
            ->assertSee('5ml')
            ->assertSee('12 Pcs 5ml Custom Combo')
            ->assertSee('1,050.00')
            ->assertSee('combos/generated/5ml-srk-sample.jpg');

        // Uploading a new 5ml sticker replaces/generates bottle mockup just like 6ml/15ml/30ml
        Storage::fake('public');
        $admin = $this->createAdmin();
        $this->actingAs($admin)->put(route('admin.custom-combos.variations.update', $var5), [
            'name' => '5ml',
            'image' => $this->makeFakeBottleWithBlackLabel('5ml-test-bottle.png'),
            'auto_detect' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.custom-combos.index'));

        $dior = ComboPerfume::where('name', 'Dior Sauvage')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.custom-combos.perfumes.update', $dior), [
            'name' => $dior->name,
            'gender' => $dior->gender,
            'is_active' => '1',
            'variation_stickers' => [
                $var5->id => $this->makeColoredSticker(10, 120, 210, 'dior-5ml.png'),
            ],
        ])->assertRedirect(route('admin.custom-combos.index'));

        $diorSticker = ComboPerfumeSticker::where('combo_perfume_id', $dior->id)
            ->where('combo_bottle_variation_id', $var5->id)
            ->first();
        $this->assertNotNull($diorSticker?->generated_image);
        Storage::disk('public')->assertExists($diorSticker->generated_image);
    }
}
