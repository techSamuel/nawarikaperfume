<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ComboPack;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMobileResponsivenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_css_contains_full_mobile_responsive_rules_and_scrollable_tables(): void
    {
        $css = file_get_contents(public_path('css/admin.css'));

        $this->assertStringContainsString('overflow-x: clip;', $css);
        $this->assertStringContainsString('.admin-sidebar-backdrop', $css);
        $this->assertStringContainsString('.admin-sidebar-close', $css);
        $this->assertStringContainsString('.admin-card-body.no-padding', $css);
        $this->assertStringContainsString('overflow-x: auto;', $css);
        $this->assertStringContainsString('.admin-grid-main-side', $css);
        $this->assertStringContainsString('.admin-grid-side-main', $css);
        $this->assertStringContainsString('.admin-settings-tabs', $css);
        $this->assertStringContainsString('grid-column: 1 / -1 !important;', $css);
        $this->assertStringContainsString('@media (max-width: 1024px)', $css);
        $this->assertStringContainsString('@media (max-width: 768px)', $css);
        $this->assertStringContainsString('@media (max-width: 640px)', $css);
    }

    public function test_every_admin_page_renders_200_with_mobile_drawer_and_responsive_layouts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer']);

        $category = Category::firstOrCreate(
            ['slug' => 'mobile-admin-cat'],
            ['name' => 'Mobile Admin Cat', 'is_active' => true]
        );
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mobile Admin Perfume 15ml',
            'slug' => 'mobile-admin-perfume-15ml',
            'price' => 399,
            'stock' => 12,
            'is_active' => true,
            'is_featured' => true,
        ]);
        ComboPack::firstOrCreate(
            ['name' => 'Mobile Test Pack'],
            ['bottle_size' => '6ml', 'item_count' => 4, 'price' => 599, 'is_active' => true]
        );
        $order = Order::create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-MOB-001',
            'name' => 'Test Buyer',
            'phone' => '01711112222',
            'address' => 'Dhanmondi, Dhaka',
            'city' => 'Dhaka',
            'subtotal' => 399,
            'shipping' => 70,
            'total' => 469,
            'status' => 'pending',
            'payment_method' => 'cod',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 399,
            'quantity' => 1,
        ]);
        $message = ContactMessage::create([
            'name' => 'Contact Sender',
            'email' => 'sender@example.com',
            'phone' => '01799998888',
            'subject' => 'Delivery inquiry',
            'message' => 'How long does Dhaka delivery take?',
            'is_read' => false,
        ]);

        $pages = [
            route('admin.dashboard') => 'admin-grid-main-side',
            route('admin.categories.index') => 'admin-table',
            route('admin.categories.create') => 'form-row',
            route('admin.categories.edit', $category) => 'form-row',
            route('admin.products.index') => 'admin-table',
            route('admin.products.create') => 'form-row',
            route('admin.products.edit', $product) => 'form-row',
            route('admin.products.organizer') => 'organizerTable',
            route('admin.screenshot-reviews.index') => 'screenshotUploadForm',
            route('admin.custom-combos.index') => 'admin-pack-row-grid',
            route('admin.orders.index') => 'bulkActionBar',
            route('admin.orders.create') => 'manual-order-grid',
            route('admin.orders.show', $order) => 'admin-modal-grid-2',
            route('admin.coupons.index') => 'admin-grid-side-main',
            route('admin.users.index') => 'admin-table',
            route('admin.users.show', $customer) => 'order-detail-grid',
            route('admin.users.edit', $customer) => 'admin-grid-2',
            route('admin.visitors.index') => 'metrics-grid',
            route('admin.contact-messages.index') => 'admin-table',
            route('admin.contact-messages.show', $message) => 'order-detail-grid',
        ];

        foreach ($pages as $url => $expectedMarker) {
            $res = $this->actingAs($admin)->get($url);
            $res->assertStatus(200);
            $res->assertSee('id="adminSidebarBackdrop"', false);
            $res->assertSee('id="sidebarClose"', false);
            $res->assertSee('class="admin-header-left"', false);
            $res->assertSee($expectedMarker, false);
        }

        // Verify ALL 11 Admin Settings tabs render cleanly with mobile-scrollable tab strip & responsive grid
        $tabs = ['general', 'smtp', 'home', 'popup', 'contact', 'chat', 'checkout', 'courier', 'tracking', 'ai', 'policies'];
        foreach ($tabs as $tab) {
            $res = $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => $tab]));
            $res->assertStatus(200);
            $res->assertSee('class="admin-settings-tabs"', false);
            $res->assertSee('class="admin-grid-2"', false);
        }
    }
}
