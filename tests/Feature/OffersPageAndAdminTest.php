<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OffersPageAndAdminTest extends TestCase
{
    use RefreshDatabase;

    private function createFixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer']);

        $cat6 = Category::firstOrCreate(['slug' => '6ml'], ['name' => '6ml', 'is_active' => true]);
        $cat15 = Category::firstOrCreate(['slug' => '15ml'], ['name' => '15ml', 'is_active' => true]);
        $cat30 = Category::firstOrCreate(['slug' => '30ml'], ['name' => '30ml', 'is_active' => true]);

        $p6 = Product::create([
            'category_id' => $cat6->id,
            'name' => 'Hawas Fire Inspired – 6ml',
            'slug' => 'hawas-fire-6ml-offer-test',
            'bottle_size' => '6ml',
            'price' => 199,
            'stock' => 10,
            'is_active' => true,
        ]);
        $p15 = Product::create([
            'category_id' => $cat15->id,
            'name' => 'Dior Sauvage Inspired – 15ml',
            'slug' => 'dior-sauvage-15ml-offer-test',
            'bottle_size' => '15ml',
            'price' => 349,
            'stock' => 10,
            'is_active' => true,
        ]);
        $p30 = Product::create([
            'category_id' => $cat30->id,
            'name' => 'Vampire Blood Inspired – 30ml',
            'slug' => 'vampire-blood-30ml-offer-test',
            'bottle_size' => '30ml',
            'price' => 549,
            'stock' => 10,
            'is_active' => true,
        ]);

        return compact('admin', 'customer', 'cat6', 'cat15', 'cat30', 'p6', 'p15', 'p30');
    }

    public function test_navbar_displays_special_offers_button_and_offers_page_shows_live_offers_and_active_promos(): void
    {
        $f = $this->createFixture();

        $liveOffer = Offer::create([
            'title' => 'Eid Flash Deal — 15ml + Free Choice 6ml',
            'badge_text' => '🔥 Flash Deal',
            'description' => 'Grab Sauvage 15ml and pick any 6ml free!',
            'offer_price' => 399,
            'original_price' => 548,
            'delivery_charge' => 0,
            'expires_at' => now()->addDays(2),
            'blank_slots' => [
                ['label' => 'Pick Your Free 6ml Perfume', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => 250],
            ],
            'is_active' => true,
        ]);
        $liveOffer->products()->attach($f['p15']->id, ['quantity' => 1, 'sort_order' => 0]);

        Offer::create([
            'title' => 'Expired Old Deal',
            'offer_price' => 199,
            'expires_at' => now()->subHour(),
            'blank_slots' => [['label' => 'Any']],
            'is_active' => true,
        ]);

        Offer::create([
            'title' => 'Paused Inactive Deal',
            'offer_price' => 199,
            'blank_slots' => [['label' => 'Any']],
            'is_active' => false,
        ]);

        Coupon::create([
            'code' => 'EID15',
            'type' => 'percent',
            'value' => 15,
            'min_order_amount' => 500,
            'max_discount' => 200,
            'expires_at' => now()->addDays(5),
            'is_active' => true,
        ]);
        Coupon::create([
            'code' => 'EXPIRED50',
            'type' => 'fixed',
            'value' => 50,
            'expires_at' => now()->subDay(),
            'is_active' => true,
        ]);
        Coupon::create([
            'code' => 'INACTIVE10',
            'type' => 'percent',
            'value' => 10,
            'is_active' => false,
        ]);

        // Home navbar shows special Offers button (desktop + mobile)
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('nav-offers-btn', false)
            ->assertSee('nav-offers-mobile-btn', false)
            ->assertSee(route('offers.index'), false);

        // Offers page displays only live offers & active non-expired promo codes
        $res = $this->get(route('offers.index'));
        $res->assertOk();
        $res->assertSee('Eid Flash Deal — 15ml + Free Choice 6ml');
        $res->assertSee('Pick Your Free 6ml Perfume');
        $res->assertSee('data-offer-countdown=', false);
        $res->assertSee('EID15');
        $res->assertDontSee('Expired Old Deal');
        $res->assertDontSee('Paused Inactive Deal');
        $res->assertDontSee('EXPIRED50');
        $res->assertDontSee('INACTIVE10');
    }

    public function test_admin_can_create_edit_toggle_and_delete_offers_with_fixed_products_and_blank_slots(): void
    {
        Storage::fake('public');
        $f = $this->createFixture();

        // Non-admin blocked
        $this->actingAs($f['customer'])->get(route('admin.offers.index'))->assertForbidden();

        // Admin index & create pages render cleanly
        $this->actingAs($f['admin'])->get(route('admin.offers.index'))->assertOk();
        $this->actingAs($f['admin'])->get(route('admin.offers.create'))->assertOk()->assertSee('adminOfferForm');

        // Reject creating offer with neither fixed products nor blank slots
        $this->actingAs($f['admin'])
            ->post(route('admin.offers.store'), [
                'title' => 'Empty Invalid Offer',
                'offer_price' => 500,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('fixed_products');

        // Create offer with 2 fixed products + 2 custom blank slots + expiry + custom delivery
        $this->actingAs($f['admin'])
            ->post(route('admin.offers.store'), [
                'title' => 'Mega Perfume Bundle',
                'badge_text' => '⚡ Super Saver',
                'description' => 'Includes 15ml & 30ml plus 2 custom picks.',
                'offer_price' => 999,
                'original_price' => 1400,
                'delivery_charge' => 0,
                'expires_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'sort_order' => 1,
                'is_active' => '1',
                'fixed_products' => [
                    ['product_id' => $f['p15']->id, 'quantity' => 1],
                    ['product_id' => $f['p30']->id, 'quantity' => 2],
                ],
                'blank_slots' => [
                    ['label' => 'Pick Any 6ml', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => $f['cat6']->id, 'max_price' => 250],
                    ['label' => 'Pick Any Perfume', 'allowed_bottle_size' => '', 'allowed_category_id' => '', 'max_price' => ''],
                ],
            ])
            ->assertRedirect(route('admin.offers.index'));

        $offer = Offer::with('products')->where('title', 'Mega Perfume Bundle')->firstOrFail();
        $this->assertEquals(999.0, (float) $offer->offer_price);
        $this->assertEquals(0.0, (float) $offer->delivery_charge);
        $this->assertCount(2, $offer->products);
        $this->assertCount(2, $offer->normalized_blank_slots);
        $this->assertSame('Pick Any 6ml', $offer->normalized_blank_slots[0]['label']);

        // Edit page & update
        $this->actingAs($f['admin'])->get(route('admin.offers.edit', $offer))->assertOk()->assertSee('Mega Perfume Bundle');
        $this->actingAs($f['admin'])
            ->put(route('admin.offers.update', $offer), [
                'title' => 'Mega Perfume Bundle Updated',
                'offer_price' => 899,
                'delivery_charge' => 50,
                'is_active' => '1',
                'fixed_products' => [
                    ['product_id' => $f['p15']->id, 'quantity' => 1],
                ],
                'blank_slots' => [
                    ['label' => 'Bonus Slot', 'allowed_bottle_size' => '6ml'],
                ],
            ])
            ->assertRedirect(route('admin.offers.index'));

        $offer->refresh();
        $this->assertSame('Mega Perfume Bundle Updated', $offer->title);
        $this->assertEquals(899.0, (float) $offer->offer_price);
        $this->assertEquals(50.0, (float) $offer->delivery_charge);
        $this->assertCount(1, $offer->normalized_blank_slots);

        // Toggle active -> inactive
        $this->actingAs($f['admin'])->patch(route('admin.offers.toggle', $offer))->assertRedirect();
        $this->assertFalse($offer->fresh()->is_active);

        // Delete
        $this->actingAs($f['admin'])->delete(route('admin.offers.destroy', $offer))->assertRedirect(route('admin.offers.index'));
        $this->assertDatabaseMissing('offers', ['id' => $offer->id]);
    }

    public function test_customer_fills_blank_slot_orders_offer_and_stock_decrements_for_all_components(): void
    {
        $f = $this->createFixture();

        $offer = Offer::create([
            'title' => 'Sauvage 15ml + Free 6ml Pick',
            'offer_price' => 399,
            'delivery_charge' => 0,
            'expires_at' => now()->addDays(2),
            'blank_slots' => [
                ['label' => 'Free 6ml Choice', 'allowed_bottle_size' => '6ml', 'allowed_category_id' => null, 'max_price' => 250],
            ],
            'is_active' => true,
        ]);
        $offer->products()->attach($f['p15']->id, ['quantity' => 1, 'sort_order' => 0]);

        // Missing blank slot selection must be rejected (422)
        $this->postJson(route('cart.add-offer'), [
            'offer_id' => $offer->id,
        ])->assertStatus(422);

        // Picking a 30ml product (price 549) for a 6ml / max 250 blank slot must be rejected (422)
        $this->postJson(route('cart.add-offer'), [
            'offer_id' => $offer->id,
            'slot_products' => [0 => $f['p30']->id],
        ])->assertStatus(422);

        // Picking a valid 6ml product (with Roll-on) succeeds
        $this->postJson(route('cart.add-offer'), [
            'offer_id' => $offer->id,
            'slot_products' => [0 => $f['p6']->id],
            'slot_bottle_types' => [0 => 'roll_on'],
            'fixed_bottle_types' => [$f['p15']->id => 'spray'],
        ])->assertOk()->assertJsonPath('product.price', 399);

        // Cart & Sidebar display the offer & selected blank-slot product with Free Delivery (৳0)
        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Sauvage 15ml + Free 6ml Pick')
            ->assertSee('Free 6ml Choice: Hawas Fire Inspired – 6ml [Roll-on]');

        $this->get(route('checkout.sidebar'))
            ->assertOk()
            ->assertSee('Sauvage 15ml + Free 6ml Pick');

        // Checkout persists OrderItem & decrements stock of BOTH fixed 15ml AND chosen 6ml slot product
        $this->post(route('checkout.store'), [
            'name' => 'Offer Buyer',
            'phone' => '01722334455',
            'address' => 'Dhanmondi, Dhaka',
            'city' => 'Dhaka',
        ])->assertRedirect();

        $order = Order::with('items')->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertEquals(399.0, (float) $order->subtotal);
        $this->assertEquals(0.0, (float) $order->shipping);
        $this->assertEquals(399.0, (float) $order->total);
        $this->assertCount(1, $order->items);
        $this->assertStringContainsString('Sauvage 15ml + Free 6ml Pick', $order->items[0]->product_name);
        $this->assertStringContainsString('Dior Sauvage Inspired – 15ml', $order->items[0]->product_name);
        $this->assertStringContainsString('Free 6ml Choice: Hawas Fire Inspired – 6ml [Roll-on]', $order->items[0]->product_name);

        // Stock decremented on both p15 (10->9) and p6 (10->9)
        $this->assertEquals(9, (int) $f['p15']->fresh()->stock);
        $this->assertEquals(9, (int) $f['p6']->fresh()->stock);

        // Expired offer cannot be added to cart
        $expiredOffer = Offer::create([
            'title' => 'Expired Offer',
            'offer_price' => 199,
            'expires_at' => now()->subMinutes(5),
            'is_active' => true,
        ]);
        $expiredOffer->products()->attach($f['p6']->id, ['quantity' => 1, 'sort_order' => 0]);

        $this->postJson(route('cart.add-offer'), [
            'offer_id' => $expiredOffer->id,
        ])->assertStatus(422);
    }

    public function test_active_maxed_out_promo_code_shows_on_offers_page_and_admin_can_edit_and_reset_usage(): void
    {
        $f = $this->createFixture();

        $coupon = Coupon::create([
            'code' => 'WELCOME150',
            'type' => 'fixed',
            'value' => 150,
            'min_order_amount' => 1600,
            'usage_limit' => 1,
            'used_count' => 1,
            'expires_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // Active promo code at 1/1 limit still appears on /offers with Limit Reached status
        $this->get(route('offers.index'))
            ->assertOk()
            ->assertSee('WELCOME150')
            ->assertSee('Limit Reached');

        // Admin Promo Codes page shows Limit Reached badge and Edit button
        $this->actingAs($f['admin'])
            ->get(route('admin.coupons.index'))
            ->assertOk()
            ->assertSee('WELCOME150')
            ->assertSee('Limit Reached')
            ->assertSee('coupon-edit-btn');

        // Admin edits WELCOME150 to Unlimited & resets used_count to 0
        $this->actingAs($f['admin'])
            ->put(route('admin.coupons.update', $coupon), [
                'code' => 'WELCOME150',
                'type' => 'fixed',
                'value' => 150,
                'min_order_amount' => 1600,
                'usage_limit' => '',
                'is_active' => '1',
                'reset_usage' => '1',
            ])
            ->assertRedirect();

        $coupon->refresh();
        $this->assertNull($coupon->usage_limit);
        $this->assertEquals(0, (int) $coupon->used_count);

        // Now WELCOME150 shows as fully claimable (Copy Code & Apply to Cart) on /offers
        $this->get(route('offers.index'))
            ->assertOk()
            ->assertSee('WELCOME150')
            ->assertSee('Copy Code')
            ->assertDontSee('Limit Reached');
    }
}
