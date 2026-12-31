<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOrderItemManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderFixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer']);

        $category = Category::firstOrCreate(
            ['slug' => 'item-mgmt-cat'],
            ['name' => 'Item Mgmt Cat', 'is_active' => true]
        );

        $productA = Product::create([
            'category_id' => $category->id,
            'name' => 'Dior Sauvage Inspired 15ml',
            'slug' => 'dior-sauvage-item-mgmt-15ml',
            'price' => 349,
            'stock' => 20,
            'is_active' => true,
        ]);

        $productB = Product::create([
            'category_id' => $category->id,
            'name' => 'Bleu de Chanel Inspired 30ml',
            'slug' => 'bleu-de-chanel-item-mgmt-30ml',
            'price' => 549,
            'sale_price' => 499,
            'stock' => 15,
            'is_active' => true,
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-ITEM-001',
            'name' => 'Test Buyer',
            'phone' => '01712345678',
            'address' => 'Banani, Dhaka',
            'city' => 'Dhaka',
            'subtotal' => 349,
            'discount' => 50,
            'shipping' => 70,
            'total' => 369,
            'status' => 'confirm',
            'payment_method' => 'cod',
        ]);

        $item = $order->items()->create([
            'product_id' => $productA->id,
            'product_name' => $productA->name,
            'price' => 349,
            'quantity' => 1,
        ]);

        return [$admin, $customer, $productA, $productB, $order, $item];
    }

    public function test_admin_order_show_page_renders_add_and_edit_item_controls(): void
    {
        [$admin, , , $productB, $order] = $this->createOrderFixture();

        $res = $this->actingAs($admin)->get(route('admin.orders.show', $order));

        $res->assertOk();
        $res->assertSee('addOrderItemPanel');
        $res->assertSee('editOrderItemModal');
        $res->assertSee($productB->name);
        $res->assertSee('order-item-edit-btn');
    }

    public function test_admin_can_add_catalog_item_with_custom_price_and_recalculate_totals(): void
    {
        [$admin, , , $productB, $order] = $this->createOrderFixture();

        $res = $this->actingAs($admin)->post(route('admin.orders.items.store', $order), [
            'product_id' => $productB->id,
            'product_name' => $productB->name,
            'price' => 450, // custom negotiated price instead of 499
            'quantity' => 2,
            'adjust_stock' => '1',
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $order->refresh();
        $productB->refresh();

        // Old subtotal 349 + (450 * 2 = 900) = 1249; minus discount 50 + shipping 70 = 1269
        $this->assertEquals(2, $order->items()->count());
        $this->assertEquals('1249.00', number_format((float) $order->subtotal, 2, '.', ''));
        $this->assertEquals('1269.00', number_format((float) $order->total, 2, '.', ''));
        $this->assertEquals(13, (int) $productB->stock);
    }

    public function test_admin_can_add_custom_non_catalog_item_to_existing_order(): void
    {
        [$admin, , , , $order] = $this->createOrderFixture();

        $res = $this->actingAs($admin)->post(route('admin.orders.items.store', $order), [
            'product_id' => null,
            'product_name' => 'Premium Gift Box + Ribbon',
            'price' => 120.50,
            'quantity' => 1,
            'adjust_stock' => '1',
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $order->refresh();
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => null,
            'product_name' => 'Premium Gift Box + Ribbon',
            'price' => 120.50,
            'quantity' => 1,
        ]);
        // 349 + 120.50 = 469.50; minus 50 discount + 70 shipping = 489.50
        $this->assertEquals('469.50', number_format((float) $order->subtotal, 2, '.', ''));
        $this->assertEquals('489.50', number_format((float) $order->total, 2, '.', ''));
    }

    public function test_admin_can_edit_existing_item_price_name_and_quantity_with_stock_delta(): void
    {
        [$admin, , $productA, , $order, $item] = $this->createOrderFixture();

        $res = $this->actingAs($admin)->put(route('admin.orders.items.update', [$order, $item]), [
            'product_name' => 'Dior Sauvage 15ml (Special Offer)',
            'price' => 299.00,
            'quantity' => 3, // delta +2 => stock 20 -> 18
            'adjust_stock' => '1',
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $item->refresh();
        $order->refresh();
        $productA->refresh();

        $this->assertSame('Dior Sauvage 15ml (Special Offer)', $item->product_name);
        $this->assertEquals('299.00', number_format((float) $item->price, 2, '.', ''));
        $this->assertEquals(3, (int) $item->quantity);
        $this->assertEquals(18, (int) $productA->stock);

        // 299 * 3 = 897; minus 50 discount + 70 shipping = 917
        $this->assertEquals('897.00', number_format((float) $order->subtotal, 2, '.', ''));
        $this->assertEquals('917.00', number_format((float) $order->total, 2, '.', ''));

        // Now reduce quantity from 3 to 1 => stock should restore by 2 (18 -> 20)
        $res2 = $this->actingAs($admin)->put(route('admin.orders.items.update', [$order, $item]), [
            'product_name' => 'Dior Sauvage 15ml (Special Offer)',
            'price' => 250.00,
            'quantity' => 1,
            'adjust_stock' => '1',
        ]);

        $res2->assertRedirect();
        $productA->refresh();
        $order->refresh();
        $this->assertEquals(20, (int) $productA->stock);
        // 250 * 1 = 250; minus 50 discount + 70 shipping = 270
        $this->assertEquals('250.00', number_format((float) $order->subtotal, 2, '.', ''));
        $this->assertEquals('270.00', number_format((float) $order->total, 2, '.', ''));
    }

    public function test_admin_can_delete_item_and_cannot_delete_last_remaining_item(): void
    {
        [$admin, , $productA, $productB, $order, $itemA] = $this->createOrderFixture();

        // Trying to delete the only item must be rejected
        $blocked = $this->actingAs($admin)->delete(route('admin.orders.items.destroy', [$order, $itemA]));
        $blocked->assertRedirect();
        $blocked->assertSessionHas('error');
        $this->assertDatabaseHas('order_items', ['id' => $itemA->id]);

        // Add a second item, then delete it and verify stock restores & total recalculates
        $itemB = $order->items()->create([
            'product_id' => $productB->id,
            'product_name' => $productB->name,
            'price' => 499,
            'quantity' => 2,
        ]);
        $order->update(['subtotal' => 1347, 'total' => 1367]);

        $deleted = $this->actingAs($admin)->delete(route('admin.orders.items.destroy', [$order, $itemB]), [
            'adjust_stock' => '1',
        ]);
        $deleted->assertRedirect();
        $deleted->assertSessionHas('success');

        $this->assertDatabaseMissing('order_items', ['id' => $itemB->id]);
        $productB->refresh();
        $order->refresh();
        $this->assertEquals(17, (int) $productB->stock); // 15 + 2 restored
        $this->assertEquals('349.00', number_format((float) $order->subtotal, 2, '.', ''));
        $this->assertEquals('369.00', number_format((float) $order->total, 2, '.', ''));
    }

    public function test_order_update_preserves_and_updates_discount_accurately(): void
    {
        [$admin, , , , $order] = $this->createOrderFixture();

        $res = $this->actingAs($admin)->put(route('admin.orders.update', $order), [
            'name' => $order->name,
            'phone' => $order->phone,
            'email' => null,
            'address' => $order->address,
            'city' => $order->city,
            'status' => $order->status,
            'shipping' => 0,
            'discount' => 49,
            'notes' => 'Free shipping promo applied',
        ]);

        $res->assertRedirect();
        $order->refresh();

        // Subtotal 349 - Discount 49 + Shipping 0 = 300
        $this->assertEquals('49.00', number_format((float) $order->discount, 2, '.', ''));
        $this->assertEquals('0.00', number_format((float) $order->shipping, 2, '.', ''));
        $this->assertEquals('300.00', number_format((float) $order->total, 2, '.', ''));
    }

    public function test_cross_order_item_tampering_returns_404_and_non_admin_is_blocked(): void
    {
        [$admin, $customer, $productA, , $order, $item] = $this->createOrderFixture();

        $otherOrder = Order::create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-ITEM-002',
            'name' => 'Other Buyer',
            'phone' => '01812345678',
            'address' => 'Gulshan, Dhaka',
            'subtotal' => 349,
            'shipping' => 70,
            'total' => 419,
            'status' => 'pending',
            'payment_method' => 'cod',
        ]);
        $otherItem = $otherOrder->items()->create([
            'product_id' => $productA->id,
            'product_name' => $productA->name,
            'price' => 349,
            'quantity' => 1,
        ]);

        // Cross-order edit/delete must 404
        $this->actingAs($admin)
            ->put(route('admin.orders.items.update', [$order, $otherItem]), [
                'product_name' => 'Tampered',
                'price' => 1,
                'quantity' => 1,
            ])
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete(route('admin.orders.items.destroy', [$order, $otherItem]))
            ->assertNotFound();

        // Non-admin customer must be forbidden / redirected
        $this->actingAs($customer)
            ->post(route('admin.orders.items.store', $order), [
                'product_name' => 'Hack Item',
                'price' => 1,
                'quantity' => 1,
            ])
            ->assertForbidden();
    }
}
