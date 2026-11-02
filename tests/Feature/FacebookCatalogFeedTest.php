<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;

class FacebookCatalogFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_facebook_catalog_feed_outputs_standard_product_ids_ordered_by_organizer_serial(): void
    {
        $category = Category::create([
            'name' => 'Perfumes',
            'slug' => 'perfumes',
            'is_active' => true,
        ]);

        // Product 1: Rank 1 in organizer (sort_order = 1)
        $prod1 = Product::create([
            'name' => 'Top Product 1',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 1,
            'fb_product_id' => '28815367904799413',
        ]);

        // Product 2: Rank 2 in organizer (sort_order = 2)
        $prod2 = Product::create([
            'name' => 'Second Product 2',
            'category_id' => $category->id,
            'price' => 1200,
            'stock' => 5,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        // Product 3: Rank 3 in organizer (sort_order = 3)
        $prod3 = Product::create([
            'name' => 'Third Product 3',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 8,
            'is_active' => true,
            'sort_order' => 3,
        ]);

        $response = $this->get('/facebook-catalog.xml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml; charset=utf-8');

        $content = $response->getContent();

        // <g:id> must match standard product ID (matching Content ID in Meta Commerce)
        $this->assertStringContainsString('<g:id>' . $prod1->id . '</g:id>', $content);
        $this->assertStringContainsString('<g:id>' . $prod2->id . '</g:id>', $content);
        $this->assertStringContainsString('<g:id>' . $prod3->id . '</g:id>', $content);

        // Verify order in feed follows Product Organizer serials (Rank 1 first)
        $pos1 = strpos($content, '<g:id>' . $prod1->id . '</g:id>');
        $pos2 = strpos($content, '<g:id>' . $prod2->id . '</g:id>');
        $pos3 = strpos($content, '<g:id>' . $prod3->id . '</g:id>');

        $this->assertTrue($pos1 < $pos2, 'Product 1 must appear before Product 2 in the XML feed');
        $this->assertTrue($pos2 < $pos3, 'Product 2 must appear before Product 3 in the XML feed');
    }

    public function test_organizer_update_order_updates_serials(): void
    {
        $category = Category::create([
            'name' => 'Combos',
            'slug' => 'combos',
            'is_active' => true,
        ]);

        $p1 = Product::create([
            'name' => 'Combo 1',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $p2 = Product::create([
            'name' => 'Combo 2',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        // Swap order: p2 first, p1 second
        $user = \App\Models\User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($user)->postJson(route('admin.products.organizer.update-order'), [
            'scope' => 'all',
            'orders' => [
                ['id' => $p2->id, 'order' => 1],
                ['id' => $p1->id, 'order' => 2],
            ]
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertEquals(1, $p2->fresh()->sort_order);
        $this->assertEquals(2, $p1->fresh()->sort_order);
    }

    public function test_optional_meta_product_id_can_be_stored(): void
    {
        $category = Category::create([
            'name' => 'Luxury',
            'slug' => 'luxury',
            'is_active' => true,
        ]);

        $user = \App\Models\User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($user)->post(route('admin.products.store'), [
            'name' => 'Dior Sauvage',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 10,
            'fb_product_id' => '28815367904799413',
        ]);

        $product = Product::where('name', 'Dior Sauvage')->first();
        $this->assertNotNull($product);
        $this->assertEquals('28815367904799413', $product->fb_product_id);
    }
}
