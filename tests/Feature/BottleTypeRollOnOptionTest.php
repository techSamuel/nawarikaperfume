<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BottleTypeRollOnOptionTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogFixture(): array
    {
        $cat6 = Category::firstOrCreate(['slug' => '6ml'], ['name' => '6ml', 'is_active' => true]);
        $cat15 = Category::firstOrCreate(['slug' => '15ml'], ['name' => '15ml', 'is_active' => true]);
        $cat5 = Category::firstOrCreate(['slug' => '5ml'], ['name' => '5ml', 'is_active' => true]);
        $cat30 = Category::firstOrCreate(['slug' => '30ml'], ['name' => '30ml', 'is_active' => true]);
        $catCombo = Category::firstOrCreate(['slug' => 'perfume'], ['name' => 'Perfume', 'is_active' => true]);

        $single5 = Product::create([
            'category_id' => $cat5->id,
            'name' => 'Dior Sauvage Inspired Perfume – 5ml',
            'slug' => 'dior-sauvage-5ml-rollon-test',
            'bottle_size' => '5ml',
            'price' => 149,
            'stock' => 20,
            'is_active' => true,
        ]);
        $single6 = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Bleu de Chanel Inspired Perfume – 6ml',
            'slug' => 'bleu-de-chanel-6ml-rollon-test',
            'bottle_size' => '6ml',
            'price' => 199,
            'stock' => 10,
            'is_active' => true,
        ]);
        $single15 = Product::create([
            'category_id' => $cat15->id,
            'name' => 'Acqua Di Gio Profumo Inspired Perfume – 15ml',
            'slug' => 'acqua-di-gio-15ml-rollon-test',
            'bottle_size' => '15ml',
            'price' => 349,
            'stock' => 5,
            'is_active' => true,
        ]);
        $single30 = Product::create([
            'category_id' => $cat30->id,
            'name' => 'Vampire Blood Inspired Perfume – 30ml',
            'slug' => 'vampire-blood-30ml-rollon-test',
            'bottle_size' => '30ml',
            'price' => 549,
            'stock' => 10,
            'is_active' => true,
        ]);

        $combo6 = Product::create([
            'category_id' => $catCombo->id,
            'name' => 'World Best Perfume Combo (8 Pcs 6ml)',
            'slug' => 'world-best-combo-6ml-rollon-test',
            'bottle_size' => 'combo',
            'price' => 999,
            'stock' => 15,
            'is_active' => true,
        ]);
        $combo15 = Product::create([
            'category_id' => $catCombo->id,
            'name' => 'Women Special Perfume Combo (4 Pcs 15ml)',
            'slug' => 'women-special-combo-15ml-rollon-test',
            'bottle_size' => 'combo',
            'price' => 899,
            'stock' => 15,
            'is_active' => true,
        ]);
        $combo30 = Product::create([
            'category_id' => $catCombo->id,
            'name' => 'Men Essential Perfume Combo (2 Pcs 30ml)',
            'slug' => 'men-essential-combo-30ml-rollon-test',
            'bottle_size' => 'combo',
            'price' => 899,
            'stock' => 15,
            'is_active' => true,
        ]);
        $combo5 = Product::create([
            'category_id' => $catCombo->id,
            'name' => 'Men Discovery Combo (12 Pcs 5ml)',
            'slug' => 'men-discovery-combo-5ml-rollon-test',
            'bottle_size' => 'combo',
            'price' => 999,
            'stock' => 15,
            'is_active' => true,
        ]);
        $comboLinked6 = Product::create([
            'category_id' => $catCombo->id,
            'name' => 'Signature Mystery Gift Box Combo',
            'slug' => 'signature-mystery-gift-box-combo',
            'bottle_size' => 'combo',
            'price' => 999,
            'stock' => 15,
            'is_active' => true,
        ]);
        $comboLinked6->comboItems()->attach($single6->id, ['quantity' => 7, 'sort_order' => 1]);

        return compact('single5', 'single6', 'single15', 'single30', 'combo6', 'combo15', 'combo30', 'combo5', 'comboLinked6');
    }

    public function test_roll_on_option_shows_only_for_6ml_and_15ml_single_and_combo_products(): void
    {
        $p = $this->seedCatalogFixture();

        // Model eligibility checks
        $this->assertFalse($p['single5']->supportsRollOn());
        $this->assertTrue($p['single6']->supportsRollOn());
        $this->assertTrue($p['single15']->supportsRollOn());
        $this->assertFalse($p['single30']->supportsRollOn());

        $this->assertTrue($p['combo6']->supportsRollOn());
        $this->assertTrue($p['combo15']->supportsRollOn());
        $this->assertFalse($p['combo30']->supportsRollOn());
        $this->assertFalse($p['combo5']->supportsRollOn());
        $this->assertTrue($p['comboLinked6']->supportsRollOn());

        // Product pages: 6ml & 15ml (single + combo) MUST render Spray (checked by default) & Roll-on
        foreach ([$p['single6'], $p['single15'], $p['combo6'], $p['combo15'], $p['comboLinked6']] as $eligible) {
            $res = $this->get(route('product.show', $eligible->slug));
            $res->assertOk();
            $res->assertSee('id="productBottleTypeSelector" data-bottle-mode="both"', false);
            $res->assertSee('name="bottle_type" value="spray" checked', false);
            $res->assertSee('name="bottle_type" value="roll_on"', false);
        }

        // Product pages: 5ml & 30ml (single + combo) MUST render the bottle selector card with ONLY Spray (no Roll-on)
        foreach ([$p['single5'], $p['single30'], $p['combo5'], $p['combo30']] as $ineligible) {
            $res = $this->get(route('product.show', $ineligible->slug));
            $res->assertOk();
            $res->assertSee('id="productBottleTypeSelector" data-bottle-mode="spray"', false);
            $res->assertSee('name="bottle_type" value="spray" checked', false);
            $res->assertDontSee('value="roll_on"', false);
        }
    }

    public function test_single_and_combo_products_default_to_spray_and_persist_roll_on_at_checkout(): void
    {
        $p = $this->seedCatalogFixture();
        $admin = User::factory()->create(['role' => 'admin']);

        // 1. Add 6ml single without bottle_type => defaults to spray
        $this->postJson(route('cart.add', $p['single6']->id), ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('product.bottle_type', 'spray');

        // 2. Add 15ml single as Roll-on AND also as Spray (coexisting in cart!)
        $this->postJson(route('cart.add', $p['single15']->id), [
            'quantity' => 2,
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', 'roll_on');

        $this->postJson(route('cart.add', $p['single15']->id), [
            'quantity' => 1,
            'bottle_type' => 'spray',
        ])->assertOk()->assertJsonPath('product.bottle_type', 'spray');

        // 3. Attempt Roll-on on 30ml single => server ignores roll_on (null)
        $this->postJson(route('cart.add', $p['single30']->id), [
            'quantity' => 1,
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', null);

        // 4. Add 6ml combo product as Roll-on
        $this->postJson(route('cart.add', $p['combo6']->id), [
            'quantity' => 1,
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', 'roll_on');

        // Sidebar and cart show Spray / Roll-on switcher for eligible items
        $this->get(route('checkout.sidebar'))
            ->assertOk()
            ->assertSee('cart-bottle-switcher')
            ->assertSee('updateCartBottleType');

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('cart-bottle-switcher');

        // Place order
        $this->post(route('checkout.store'), [
            'name' => 'Roll On Buyer',
            'phone' => '01711223344',
            'address' => 'Uttara, Dhaka',
            'city' => 'Dhaka',
        ])->assertRedirect();

        $order = Order::with('items')->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertCount(5, $order->items);

        // Verify 15ml stock decremented by total (2 roll-on + 1 spray = 3 -> 5 - 3 = 2)
        $this->assertEquals(2, (int) $p['single15']->fresh()->stock);

        $itemByDesc = $order->items->keyBy('product_name');

        // 6ml default spray
        $i6 = $itemByDesc->get($p['single6']->name);
        $this->assertNotNull($i6);
        $this->assertSame('spray', $i6->bottle_type);

        // 15ml roll-on & 15ml spray both persisted separately
        $i15Roll = $itemByDesc->get($p['single15']->name . ' [Roll-on]');
        $this->assertNotNull($i15Roll);
        $this->assertSame('roll_on', $i15Roll->bottle_type);
        $this->assertEquals(2, (int) $i15Roll->quantity);

        $i15Spray = $itemByDesc->get($p['single15']->name);
        $this->assertNotNull($i15Spray);
        $this->assertSame('spray', $i15Spray->bottle_type);
        $this->assertEquals(1, (int) $i15Spray->quantity);

        // 30ml ignored roll-on
        $i30 = $itemByDesc->get($p['single30']->name);
        $this->assertNotNull($i30);
        $this->assertNull($i30->bottle_type);

        // 6ml combo product persisted as roll-on
        $iCombo6 = $itemByDesc->get($p['combo6']->name . ' [Roll-on]');
        $this->assertNotNull($iCombo6);
        $this->assertSame('roll_on', $iCombo6->bottle_type);

        // Order confirmation & Admin Order Show display the Roll-on badge clearly
        $this->get(route('order.confirmation', $order->order_number))
            ->assertOk()
            ->assertSee('Roll-on');

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('ROLL-ON');
    }

    public function test_custom_combo_packs_support_roll_on_only_for_6ml_and_15ml(): void
    {
        $pack6 = ComboPack::create([
            'name' => '8 Pcs 6ml Custom Combo',
            'bottle_size' => '6ml',
            'item_count' => 2,
            'price' => 999,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $pack15 = ComboPack::create([
            'name' => '4 Pcs 15ml Custom Combo',
            'bottle_size' => '15ml',
            'item_count' => 2,
            'price' => 899,
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $pack30 = ComboPack::create([
            'name' => '2 Pcs 30ml Custom Combo',
            'bottle_size' => '30ml',
            'item_count' => 2,
            'price' => 899,
            'is_active' => true,
            'sort_order' => 3,
        ]);
        $pack5 = ComboPack::create([
            'name' => '12 Pcs 5ml Custom Combo',
            'bottle_size' => '5ml',
            'item_count' => 2,
            'price' => 999,
            'is_active' => true,
            'sort_order' => 4,
        ]);

        $perfume = ComboPerfume::create([
            'name' => 'Dior Sauvage',
            'gender' => 'male',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->assertTrue($pack6->supportsRollOn());
        $this->assertTrue($pack15->supportsRollOn());
        $this->assertFalse($pack30->supportsRollOn());
        $this->assertFalse($pack5->supportsRollOn());

        // When the default/first pack is 5ml (seeded sort_order 0), box stays visible showing ONLY Spray (Roll-on card hidden)
        $comboPage5First = $this->get(route('custom-combo.index'));
        $comboPage5First->assertOk();
        $comboPage5First->assertSee('id="comboBottleTypeWrap"', false);
        $comboPage5First->assertSee('class="bottle-type-grid is-single-option" id="comboBottleTypeGrid"', false);
        $comboPage5First->assertSee('id="comboBottleTypeRollOnOption" data-combo-bottle-option="roll_on" style="display: none;"', false);
        $comboPage5First->assertSee('name="bottle_type" id="comboBottleTypeInput" value=""', false);
        $comboPage5First->assertSee('data-supports-roll-on="1"', false);
        $comboPage5First->assertSee('data-supports-roll-on="0"', false);

        // When a 6ml pack is first, both Spray (default) & Roll-on cards are visible
        $pack6->update(['sort_order' => -10]);
        $comboPage6First = $this->get(route('custom-combo.index'));
        $comboPage6First->assertOk();
        $comboPage6First->assertSee('id="comboBottleTypeWrap"', false);
        $comboPage6First->assertSee('id="comboBottleTypeRollOnOption" data-combo-bottle-option="roll_on" style="display: flex;"', false);
        $comboPage6First->assertSee('name="bottle_type" id="comboBottleTypeInput" value="spray"', false);
        $comboPage6First->assertSee('name="combo_bottle_type_ui" value="spray" checked', false);

        // 15ml combo with roll_on => accepted
        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack15->id,
            'perfumes' => [$perfume->id => 2],
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', 'roll_on');

        // 6ml combo with no bottle_type => defaults to spray
        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack6->id,
            'perfumes' => [$perfume->id => 2],
        ])->assertOk()->assertJsonPath('product.bottle_type', 'spray');

        // 30ml combo with roll_on => rejected/normalized to null
        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack30->id,
            'perfumes' => [$perfume->id => 2],
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', null);

        // 5ml combo with roll_on => rejected/normalized to null
        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack5->id,
            'perfumes' => [$perfume->id => 2],
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', null);

        $this->post(route('checkout.store'), [
            'name' => 'Combo Buyer',
            'phone' => '01811223344',
            'address' => 'Mirpur, Dhaka',
        ])->assertRedirect();

        $order = Order::with('items')->latest('id')->first();
        $this->assertCount(4, $order->items);

        $names = $order->items->pluck('bottle_type', 'product_name')->all();
        $this->assertSame('roll_on', $names['4 Pcs 15ml Custom Combo [Roll-on] (Dior Sauvage (x2))'] ?? 'MISSING');
        $this->assertSame('spray', $names['8 Pcs 6ml Custom Combo (Dior Sauvage (x2))'] ?? 'MISSING');
        $this->assertArrayHasKey('2 Pcs 30ml Custom Combo (Dior Sauvage (x2))', $names);
        $this->assertNull($names['2 Pcs 30ml Custom Combo (Dior Sauvage (x2))']);
        $this->assertArrayHasKey('12 Pcs 5ml Custom Combo (Dior Sauvage (x2))', $names);
        $this->assertNull($names['12 Pcs 5ml Custom Combo (Dior Sauvage (x2))']);
    }

    public function test_cart_update_switches_between_spray_and_roll_on_and_updates_roll_on_quantity(): void
    {
        $p = $this->seedCatalogFixture();

        // Add 6ml single (defaults to spray, key = "{id}")
        $this->postJson(route('cart.add', $p['single6']->id), ['quantity' => 1])->assertOk();

        // Switch from spray -> roll_on via cart.update
        $switchRes = $this->patchJson(route('cart.update', (string) $p['single6']->id), [
            'bottle_type' => 'roll_on',
        ]);
        $switchRes->assertOk()->assertJsonPath('cart_key', $p['single6']->id . '_roll_on');

        // Update quantity on the roll_on cart key
        $qtyRes = $this->patchJson(route('cart.update', $p['single6']->id . '_roll_on'), [
            'quantity' => 3,
        ]);
        $qtyRes->assertOk();

        $cart = session('cart', []);
        $this->assertArrayNotHasKey((string) $p['single6']->id, $cart);
        $this->assertArrayHasKey($p['single6']->id . '_roll_on', $cart);
        $this->assertEquals(3, (int) $cart[$p['single6']->id . '_roll_on']['quantity']);
        $this->assertSame('roll_on', $cart[$p['single6']->id . '_roll_on']['bottle_type']);
    }

    public function test_admin_can_configure_spray_roll_on_or_both_with_custom_default_on_create_and_edit(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $cat = Category::firstOrCreate(['slug' => 'custom-opt-cat'], ['name' => 'Perfume', 'is_active' => true]);

        // 1. Add Product page renders bottle type option & default dropdowns
        $this->actingAs($admin)
            ->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('id="bottle_type_option"', false)
            ->assertSee('id="default_bottle_type"', false);

        // 2. Create a 30ml product overridden to Both with Default = Roll-on
        $fakeImg = \Illuminate\Http\UploadedFile::fake()->image('perfume.jpg', 300, 300);
        $this->actingAs($admin)
            ->post(route('admin.products.store'), [
                'name' => 'Custom Override Attar 30ml',
                'category_id' => $cat->id,
                'bottle_size' => '30ml',
                'bottle_type_option' => 'both',
                'default_bottle_type' => 'roll_on',
                'price' => 599,
                'stock' => 10,
                'image' => $fakeImg,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Custom Override Attar 30ml')->firstOrFail();
        $this->assertSame('both', $product->bottle_type_option);
        $this->assertSame('roll_on', $product->default_bottle_type);
        $this->assertTrue($product->supportsRollOn());
        $this->assertSame('roll_on', $product->resolvedDefaultBottleType());

        // Product page pre-selects Roll-on as default
        $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertSee('id="productBottleTypeSelector"', false)
            ->assertSee('name="bottle_type" value="roll_on" checked', false);

        // Adding without bottle_type uses admin's chosen default (roll_on)
        $this->postJson(route('cart.add', $product->id), ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('product.bottle_type', 'roll_on');
        session()->forget('cart');

        // 3. Edit Product page renders saved values and lets admin switch to Roll-on Only
        $this->actingAs($admin)
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('id="bottle_type_option"', false)
            ->assertSee('id="default_bottle_type"', false);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), [
                'name' => $product->name,
                'category_id' => $cat->id,
                'bottle_size' => '15ml',
                'bottle_type_option' => 'roll_on',
                'price' => 399,
                'stock' => 10,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertSame('roll_on', $product->resolvedBottleTypeOption());
        $this->assertFalse($product->supportsRollOn());

        // Product page shows ONLY the Roll-on card (no Spray card), cart forces roll_on even if spray submitted
        $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertSee('id="productBottleTypeSelector" data-bottle-mode="roll_on"', false)
            ->assertSee('name="bottle_type" value="roll_on" checked', false)
            ->assertDontSee('name="bottle_type" value="spray"', false);

        $this->postJson(route('cart.add', $product->id), [
            'quantity' => 1,
            'bottle_type' => 'spray',
        ])->assertOk()->assertJsonPath('product.bottle_type', 'roll_on');
        session()->forget('cart');

        // 4. Edit same 15ml product to Spray Only => shows ONLY the Spray card (no Roll-on card)
        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), [
                'name' => $product->name,
                'category_id' => $cat->id,
                'bottle_size' => '15ml',
                'bottle_type_option' => 'spray',
                'price' => 399,
                'stock' => 10,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertSame('spray', $product->resolvedBottleTypeOption());
        $this->assertFalse($product->supportsRollOn());

        $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertSee('id="productBottleTypeSelector" data-bottle-mode="spray"', false)
            ->assertSee('name="bottle_type" value="spray" checked', false)
            ->assertDontSee('name="bottle_type" value="roll_on"', false);

        $this->postJson(route('cart.add', $product->id), [
            'quantity' => 1,
            'bottle_type' => 'roll_on',
        ])->assertOk()->assertJsonPath('product.bottle_type', null);
    }
}
