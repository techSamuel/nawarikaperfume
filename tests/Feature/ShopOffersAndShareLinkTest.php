<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ShopOffersAndShareLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_admin_can_list_fixed_and_custom_offers_directly_on_shop_page_and_live_search(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cat6 = Category::create(['name' => 'Test Perfume 6ml', 'slug' => 'test-perfume-6ml', 'is_active' => true]);
        $catCombo = Category::create(['name' => 'Test Combo Packages', 'slug' => 'test-combo-packages', 'is_active' => true]);

        $dior = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Test Dior Sauvage 6ml',
            'slug' => 'test-dior-sauvage-6ml',
            'price' => 200,
            'stock' => 20,
            'bottle_size' => '6ml',
            'gender' => 'male',
            'is_active' => true,
        ]);

        // Create Fixed Offer listed in Shop under Combo Packages
        $this->actingAs($admin)
            ->post(route('admin.offers.store'), [
                'title' => 'Signature Fixed Trio 6ml',
                'badge_text' => 'Hot Trio',
                'offer_price' => 450,
                'original_price' => 600,
                'delivery_charge' => 0,
                'is_active' => 1,
                'show_in_shop' => 1,
                'shop_category_id' => $catCombo->id,
                'fixed_products' => [
                    ['product_id' => $dior->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect(route('admin.offers.index'));

        // Create Custom Blank-Slot Offer initially NOT in shop, then toggle ON in 1 click
        $this->actingAs($admin)
            ->post(route('admin.offers.store'), [
                'title' => '3 pcs Custom 6ml Offer',
                'badge_text' => 'Custom Trio',
                'offer_price' => 499,
                'original_price' => 650,
                'is_active' => 1,
                'show_in_shop' => 0,
                'blank_slots' => [
                    ['label' => 'Choose Perfume #1', 'allowed_bottle_size' => '6ml'],
                    ['label' => 'Choose Perfume #2', 'allowed_bottle_size' => '6ml'],
                ],
            ])
            ->assertRedirect(route('admin.offers.index'));

        $fixedOffer = Offer::where('title', 'Signature Fixed Trio 6ml')->firstOrFail();
        $customOffer = Offer::where('title', '3 pcs Custom 6ml Offer')->firstOrFail();

        $this->assertTrue((bool) $fixedOffer->show_in_shop);
        $this->assertFalse((bool) $customOffer->show_in_shop);

        // Before toggling custom offer on: /shop shows fixed offer but NOT custom offer
        $this->get(route('shop'))
            ->assertOk()
            ->assertSee('Signature Fixed Trio 6ml')
            ->assertDontSee('3 pcs Custom 6ml Offer');

        // 1-click Admin Toggle Shop puts Custom Offer directly into /shop
        $this->actingAs($admin)
            ->patch(route('admin.offers.toggle-shop', $customOffer))
            ->assertRedirect();

        $customOffer->refresh();
        $this->assertTrue((bool) $customOffer->show_in_shop);

        // Now BOTH fixed & custom offers render directly on /shop
        $this->get(route('shop'))
            ->assertOk()
            ->assertSee('Signature Fixed Trio 6ml')
            ->assertSee('3 pcs Custom 6ml Offer')
            ->assertSee(route('offers.show', $fixedOffer->slug), false)
            ->assertSee(route('offers.show', $customOffer->slug), false)
            ->assertSee('shop-offer-add-form', false);

        // Category filter matches fixed offer's shop_category_id
        $this->get(route('shop', ['category' => 'test-combo-packages']))
            ->assertOk()
            ->assertSee('Signature Fixed Trio 6ml')
            ->assertDontSee('3 pcs Custom 6ml Offer');

        // Search filter matches offer directly even if 0 regular products match
        $this->get(route('shop', ['search' => 'Custom 6ml Offer']))
            ->assertOk()
            ->assertSee('3 pcs Custom 6ml Offer')
            ->assertDontSee('No products found');

        // Live search JSON includes shop-listed offers with direct /offers/{slug} URL
        $this->getJson(route('api.products.search', ['q' => 'Custom 6ml']))
            ->assertOk()
            ->assertJsonFragment([
                'name' => '3 pcs Custom 6ml Offer',
                'url' => route('offers.show', $customOffer->slug),
            ]);

        // Direct Fixed Offer order from /shop works via /cart/add-offer
        $this->postJson(route('cart.add-offer'), [
            'offer_id' => $fixedOffer->id,
            'quantity' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_offer_can_be_viewed_and_customized_selection_shared_as_link(): void
    {
        $cat6 = Category::create(['name' => 'Test Share 6ml', 'slug' => 'test-share-6ml', 'is_active' => true]);
        $cat30 = Category::create(['name' => 'Test Share 30ml', 'slug' => 'test-share-30ml', 'is_active' => true]);

        $p1 = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Test Bleu de Chanel 6ml',
            'slug' => 'test-bleu-de-chanel-6ml',
            'price' => 199,
            'stock' => 15,
            'bottle_size' => '6ml',
            'gender' => 'male',
            'bottle_type_option' => 'both',
            'default_bottle_type' => 'spray',
            'is_active' => true,
        ]);
        $p2 = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Test Vampire Blood 6ml',
            'slug' => 'test-vampire-blood-6ml',
            'price' => 199,
            'stock' => 15,
            'bottle_size' => '6ml',
            'gender' => 'unisex',
            'bottle_type_option' => 'both',
            'default_bottle_type' => 'spray',
            'is_active' => true,
        ]);
        $p30 = Product::create([
            'category_id' => $cat30->id,
            'name' => 'Test Creed Aventus 30ml',
            'slug' => 'test-creed-aventus-30ml',
            'price' => 549,
            'stock' => 10,
            'bottle_size' => '30ml',
            'gender' => 'male',
            'bottle_type_option' => 'spray',
            'is_active' => true,
        ]);

        $offer = Offer::create([
            'title' => 'Shareable Custom Combo',
            'slug' => 'shareable-custom-combo',
            'description' => 'Pick your 2 favorite 6ml perfumes and share your link!',
            'offer_price' => 350,
            'original_price' => 450,
            'is_active' => true,
            'show_in_shop' => true,
            'blank_slots' => [
                ['label' => 'Slot #1', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => null],
                ['label' => 'Slot #2', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => null],
            ],
        ]);
        $offer->products()->sync([$p1->id => ['quantity' => 1, 'sort_order' => 0]]);

        // Base view loads cleanly with share link box
        $this->get(route('offers.show', $offer->slug))
            ->assertOk()
            ->assertSee('Shareable Custom Combo')
            ->assertSee('offerLiveShareUrl', false)
            ->assertSee('offerShareWhatsappBtn', false)
            ->assertDontSee('id="offerSharedLoadedBanner"', false);

        // Shared URL with custom slots (?s=p1:r,p2:s) and fixed bottle (?fb=p1:r) hydrates both & shows shared banner
        $sharedUrl = route('offers.show', $offer->slug) . "?s={$p1->id}:r,{$p2->id}:s&fb={$p1->id}:r";
        $this->get($sharedUrl)
            ->assertOk()
            ->assertSee('id="offerSharedLoadedBanner"', false)
            ->assertSee('Test Bleu de Chanel 6ml (Roll-on), Test Vampire Blood 6ml (Spray)', false)
            ->assertSee('"product_id":' . $p1->id, false)
            ->assertSee('"bottle_type":"roll_on"', false)
            ->assertSee('"product_id":' . $p2->id, false)
            ->assertSee('value="roll_on"', false);

        // Invalid product in shared URL (30ml product in 6ml slot) is safely ignored
        $badSharedUrl = route('offers.show', $offer->slug) . "?s={$p30->id}:s,";
        $this->get($badSharedUrl)
            ->assertOk()
            ->assertDontSee('id="offerSharedLoadedBanner"', false);

        // Inactive offer returns 404 to public guests, but 200 preview to Admins
        $offer->update(['is_active' => false]);
        $this->get(route('offers.show', $offer->slug))->assertNotFound();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('offers.show', $offer->slug))
            ->assertOk()
            ->assertSee('Admin Preview Mode');
    }
}
