<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OffersOrganizerFeedsAndShareLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
    }

    public function test_offers_are_organizable_in_product_organizer_interleaved_in_shop_and_present_in_fb_and_google_xml(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        // Clear seeded products so serial ordering assertions are exact
        Product::query()->delete();
        Category::query()->delete();

        $cat = Category::create(['name' => 'Org Test Cat', 'slug' => 'org-test-cat', 'is_active' => true]);

        $pFirst = Product::create([
            'category_id' => $cat->id,
            'name' => 'Alpha First Perfume 6ml',
            'slug' => 'alpha-first-6ml',
            'price' => 200,
            'stock' => 20,
            'bottle_size' => '6ml',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        $pThird = Product::create([
            'category_id' => $cat->id,
            'name' => 'Gamma Third Perfume 6ml',
            'slug' => 'gamma-third-6ml',
            'price' => 250,
            'stock' => 20,
            'bottle_size' => '6ml',
            'sort_order' => 30,
            'is_active' => true,
        ]);

        $shopOffer = Offer::create([
            'title' => 'Beta Middle Shop Offer',
            'slug' => 'beta-middle-shop-offer',
            'description' => 'Organized right between Alpha and Gamma!',
            'offer_price' => 450,
            'original_price' => 600,
            'delivery_charge' => 0,
            'sort_order' => 99,
            'is_active' => true,
            'show_in_shop' => true,
            'shop_category_id' => $cat->id,
            'blank_slots' => [
                ['label' => 'Slot #1', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => null],
            ],
        ]);

        $inactiveOffer = Offer::create([
            'title' => 'Hidden Inactive Offer',
            'slug' => 'hidden-inactive-offer',
            'offer_price' => 300,
            'is_active' => false,
            'show_in_shop' => true,
            'blank_slots' => [
                ['label' => 'Slot #1', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => null],
            ],
        ]);

        // Organizer scopes show shop offer in 'all', 'category', and 'offers'
        $this->actingAs($admin)
            ->get(route('admin.products.organizer', ['scope' => 'all']))
            ->assertOk()
            ->assertSee('Beta Middle Shop Offer')
            ->assertSee('data-kind="offer"', false)
            ->assertSee('offer_' . $shopOffer->id);

        $this->actingAs($admin)
            ->get(route('admin.products.organizer', ['scope' => 'offers']))
            ->assertOk()
            ->assertSee('Beta Middle Shop Offer')
            ->assertSee('Hidden Inactive Offer');

        // Reorder via Product Organizer AJAX: Alpha (#1) -> Beta Shop Offer (#2) -> Gamma (#3)
        $this->actingAs($admin)
            ->postJson(route('admin.products.organizer.update-order'), [
                'scope' => 'all',
                'orders' => [
                    ['id' => $pFirst->id, 'kind' => 'product', 'order' => 1],
                    ['id' => $shopOffer->id, 'kind' => 'offer', 'order' => 2],
                    ['id' => $pThird->id, 'kind' => 'product', 'order' => 3],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(1, (int) $pFirst->fresh()->sort_order);
        $this->assertSame(2, (int) $shopOffer->fresh()->sort_order);
        $this->assertSame(3, (int) $pThird->fresh()->sort_order);

        // /shop interleaves in EXACT Product Organizer order: Alpha -> Beta Offer -> Gamma
        $shopHtml = $this->get(route('shop'))->assertOk()->getContent();
        $posAlpha = strpos($shopHtml, 'Alpha First Perfume 6ml');
        $posBeta = strpos($shopHtml, 'Beta Middle Shop Offer');
        $posGamma = strpos($shopHtml, 'Gamma Third Perfume 6ml');
        $this->assertNotFalse($posAlpha);
        $this->assertNotFalse($posBeta);
        $this->assertNotFalse($posGamma);
        $this->assertTrue($posAlpha < $posBeta && $posBeta < $posGamma, 'Shop grid must interleave offers in exact Organizer sort_order.');

        // Facebook Catalog XML contains live offer in exact Organizer order & excludes inactive offer
        $fbRes = $this->get(route('facebook.catalog.feed'))->assertOk();
        $fbXml = $fbRes->getContent();
        $this->assertNotFalse(simplexml_load_string($fbXml));
        $this->assertStringContainsString('<g:id>offer_' . $shopOffer->id . '</g:id>', $fbXml);
        $this->assertStringContainsString(route('offers.show', $shopOffer->slug), $fbXml);
        $this->assertStringContainsString('<g:price>600.00 BDT</g:price>', $fbXml);
        $this->assertStringContainsString('<g:sale_price>450.00 BDT</g:sale_price>', $fbXml);
        $this->assertStringNotContainsString('Hidden Inactive Offer', $fbXml);
        $this->assertTrue(
            strpos($fbXml, 'Alpha First Perfume 6ml') < strpos($fbXml, 'Beta Middle Shop Offer')
            && strpos($fbXml, 'Beta Middle Shop Offer') < strpos($fbXml, 'Gamma Third Perfume 6ml')
        );

        // Google Merchant Feed XML contains live offer in exact Organizer order & excludes inactive offer
        $gRes = $this->get(route('google.merchant.feed'))->assertOk();
        $gXml = $gRes->getContent();
        $this->assertNotFalse(simplexml_load_string($gXml));
        $this->assertStringContainsString('<g:id>offer_' . $shopOffer->id . '</g:id>', $gXml);
        $this->assertStringContainsString(route('offers.show', $shopOffer->slug), $gXml);
        $this->assertStringContainsString('<g:availability>in_stock</g:availability>', $gXml);
        $this->assertStringContainsString('<g:sale_price>450.00 BDT</g:sale_price>', $gXml);
        $this->assertStringNotContainsString('Hidden Inactive Offer', $gXml);
        $this->assertTrue(
            strpos($gXml, 'Alpha First Perfume 6ml') < strpos($gXml, 'Beta Middle Shop Offer')
            && strpos($gXml, 'Beta Middle Shop Offer') < strpos($gXml, 'Gamma Third Perfume 6ml')
        );
    }

    public function test_custom_combo_share_link_hydrates_and_direct_orders_persist_share_urls_for_offers_and_combos(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::updateOrCreate(['key' => 'buy_via_whatsapp_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_number'], ['value' => '01711223344']);
        Setting::updateOrCreate(['key' => 'buy_via_messenger_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'messenger_username'], ['value' => 'nawarikapage']);
        Cache::forget('site_settings');

        $cat6 = Category::create(['name' => 'Share Flow 6ml', 'slug' => 'share-flow-6ml', 'is_active' => true]);
        $prodA = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Shareable Aventus 6ml',
            'slug' => 'shareable-aventus-6ml',
            'price' => 199,
            'stock' => 25,
            'bottle_size' => '6ml',
            'bottle_type_option' => 'both',
            'default_bottle_type' => 'spray',
            'is_active' => true,
        ]);

        $offer = Offer::create([
            'title' => 'Direct Order Custom Offer',
            'slug' => 'direct-order-custom-offer',
            'offer_price' => 350,
            'is_active' => true,
            'show_in_shop' => true,
            'blank_slots' => [
                ['label' => 'Pick #1', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => null],
            ],
        ]);

        $pack = ComboPack::create([
            'name' => '3 Pcs 6ml Custom Pack',
            'bottle_size' => '6ml',
            'item_count' => 3,
            'price' => 499,
            'is_active' => true,
            'sort_order' => 0,
        ]);
        $cp1 = ComboPerfume::create(['name' => 'Combo Sauvage', 'gender' => 'male', 'is_active' => true, 'sort_order' => 0]);
        $cp2 = ComboPerfume::create(['name' => 'Combo Hawas', 'gender' => 'male', 'is_active' => true, 'sort_order' => 1]);

        // 1. Custom Combo page renders share bar & hydrates shared URL (?pack=...&b=r&p=cp1:2,cp2:1)
        $this->get(route('custom-combo.index'))
            ->assertOk()
            ->assertSee('comboLiveShareUrl', false)
            ->assertDontSee('id="comboSharedLoadedBanner"', false);

        $comboShareUrl = route('custom-combo.index') . "?pack={$pack->id}&b=r&p={$cp1->id}:2,{$cp2->id}:1";
        $this->get($comboShareUrl)
            ->assertOk()
            ->assertSee('id="comboSharedLoadedBanner"', false)
            ->assertSee('Combo Sauvage ×2, Combo Hawas', false)
            ->assertSee('"bottle_type":"roll_on"', false);

        // 2. Offer show page renders WhatsApp & Messenger buy buttons wired to customized share link
        $this->get(route('offers.show', $offer->slug))
            ->assertOk()
            ->assertSee('orderOfferViaChat(\'whatsapp\')', false)
            ->assertSee('orderOfferViaChat(\'messenger\')', false);

        // 3. Add BOTH customized Offer (Roll-on) and customized Combo (Roll-on) to cart and place direct order
        $this->postJson(route('cart.add-offer'), [
            'offer_id' => $offer->id,
            'quantity' => 1,
            'slot_products' => [0 => $prodA->id],
            'slot_bottle_types' => [0 => 'roll_on'],
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson(route('cart.add-combo'), [
            'combo_pack_id' => $pack->id,
            'bottle_type' => 'roll_on',
            'quantity' => 1,
            'perfumes' => [
                $cp1->id => 2,
                $cp2->id => 1,
            ],
        ])->assertOk()->assertJsonPath('success', true);

        $checkoutRes = $this->post(route('checkout.store'), [
            'name' => 'Test Buyer',
            'phone' => '01755667788',
            'city' => 'Dhaka',
            'address' => 'Banani Road 11, Dhaka',
        ]);
        $checkoutRes->assertRedirect();

        $order = Order::with('items')->latest('id')->firstOrFail();
        $this->assertCount(2, $order->items);

        $offerOrderItem = $order->items->first(fn ($i) => str_contains($i->product_name, 'Direct Order Custom Offer'));
        $comboOrderItem = $order->items->first(fn ($i) => str_contains($i->product_name, '3 Pcs 6ml Custom Pack'));

        $this->assertNotNull($offerOrderItem);
        $this->assertNotNull($comboOrderItem);

        // Exact customized shareable links persisted on OrderItem rows!
        $this->assertStringContainsString('/offers/direct-order-custom-offer', (string) $offerOrderItem->share_url);
        $this->assertStringContainsString($prodA->id . '%3Ar', (string) $offerOrderItem->share_url);

        $this->assertStringContainsString('/custom-combo', (string) $comboOrderItem->share_url);
        $this->assertStringContainsString('pack=' . $pack->id, (string) $comboOrderItem->share_url);
        $this->assertStringContainsString('b=r', (string) $comboOrderItem->share_url);

        // Admin Order Detail displays both clickable share links!
        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('View Link ↗', false)
            ->assertSee('/offers/direct-order-custom-offer', false)
            ->assertSee('/custom-combo', false);

        // Order Confirmation page displays both clickable share links!
        $this->get(route('order.confirmation', $order->order_number))
            ->assertOk()
            ->assertSee('/offers/direct-order-custom-offer', false)
            ->assertSee('/custom-combo', false);

        // Order Track API returns share_url on each ordered item!
        $this->getJson(route('order.track', ['query' => $order->order_number]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['share_url' => $offerOrderItem->share_url])
            ->assertJsonFragment(['share_url' => $comboOrderItem->share_url]);
    }

    public function test_offer_1_to_1_product_main_image_crops_square_and_shows_in_shop_facebook_and_google_xml(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $cat6 = Category::create(['name' => 'Square Test 6ml', 'slug' => 'square-test-6ml', 'is_active' => true]);
        $prod = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Square Test Perfume 6ml',
            'slug' => 'square-test-perfume-6ml',
            'price' => 200,
            'stock' => 10,
            'bottle_size' => '6ml',
            'is_active' => true,
        ]);

        // Upload wide 16:9 banner + rectangular product_image (auto-cropped to exact 1:1!)
        $wideBanner = \Illuminate\Http\UploadedFile::fake()->image('banner.jpg', 1200, 675);
        $squareInput = \Illuminate\Http\UploadedFile::fake()->image('main-prod.png', 900, 600);

        $this->actingAs($admin)
            ->post(route('admin.offers.store'), [
                'title' => 'Square Catalog Offer',
                'offer_price' => 400,
                'original_price' => 600,
                'is_active' => 1,
                'show_in_shop' => 1,
                'image' => $wideBanner,
                'product_image' => $squareInput,
                'fixed_products' => [
                    ['product_id' => $prod->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect(route('admin.offers.index'));

        $offer = Offer::where('title', 'Square Catalog Offer')->firstOrFail();
        $this->assertNotEmpty($offer->image);
        $this->assertNotEmpty($offer->product_image);
        $this->assertNotSame($offer->image, $offer->product_image);

        // Verify stored product_image is an exact 1:1 square image on disk
        $savedSquarePath = \Illuminate\Support\Facades\Storage::disk('public')->path($offer->product_image);
        $this->assertFileExists($savedSquarePath);
        $dims = @getimagesize($savedSquarePath);
        $this->assertIsArray($dims);
        $this->assertSame($dims[0], $dims[1], 'Offer product_image must be saved at exact 1:1 aspect ratio.');
        $this->assertSame(600, $dims[0]);

        $squareUrl = asset('uploads/' . $offer->product_image);
        $bannerUrl = asset('uploads/' . $offer->image);

        // Shop page uses 1:1 product_image
        $this->get(route('shop'))
            ->assertOk()
            ->assertSee($squareUrl, false);

        // Offers page uses wide banner image
        $this->get(route('offers.index'))
            ->assertOk()
            ->assertSee($bannerUrl, false);

        // Live search JSON uses 1:1 product_image
        $this->getJson(route('api.products.search', ['q' => 'Square Catalog']))
            ->assertOk()
            ->assertJsonFragment(['image_url' => $squareUrl]);

        // Facebook Catalog XML uses 1:1 product_image as g:image_link and wide banner as g:additional_image_link
        $fbXml = $this->get(route('facebook.catalog.feed'))->assertOk()->getContent();
        $this->assertStringContainsString('<g:image_link>' . $squareUrl . '</g:image_link>', $fbXml);
        $this->assertStringContainsString('<g:additional_image_link>' . $bannerUrl . '</g:additional_image_link>', $fbXml);

        // Google Merchant Feed XML uses 1:1 product_image as g:image_link and wide banner as g:additional_image_link
        $gXml = $this->get(route('google.merchant.feed'))->assertOk()->getContent();
        $this->assertStringContainsString('<g:image_link>' . $squareUrl . '</g:image_link>', $gXml);
        $this->assertStringContainsString('<g:additional_image_link>' . $bannerUrl . '</g:additional_image_link>', $gXml);

        // Admin can remove 1:1 product_image and it falls back cleanly to wide banner
        $this->actingAs($admin)
            ->put(route('admin.offers.update', $offer), [
                'title' => 'Square Catalog Offer',
                'offer_price' => 400,
                'original_price' => 600,
                'is_active' => 1,
                'show_in_shop' => 1,
                'remove_product_image' => 1,
                'fixed_products' => [
                    ['product_id' => $prod->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect(route('admin.offers.index'));

        $offer->refresh();
        $this->assertNull($offer->product_image);
        $this->assertSame($bannerUrl, $offer->catalog_image_url);
    }
}
