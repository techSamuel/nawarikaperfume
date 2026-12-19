<?php

namespace Tests\Feature;

use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Order;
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
        $homeRes->assertSee('Customise Your Perfume Combo');
        $homeRes->assertSee('4 Pcs 15ml Signature Pack');
        $homeRes->assertSee('Oud Wood');
        $homeRes->assertSee('Amber Night');
        $homeRes->assertSee('combos/variations/15ml-bottle.png');
        $homeRes->assertSee('combos/perfumes/amber.jpg');
        $homeRes->assertSee('♂ Male', false);
        $homeRes->assertSee('♀ Female', false);
        $homeRes->assertSee('data-gender="male"', false);
        $homeRes->assertSee('data-gender="female"', false);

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
}
