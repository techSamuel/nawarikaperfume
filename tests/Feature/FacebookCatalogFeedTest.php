<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Product;
use App\Models\Category;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;

class FacebookCatalogFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_facebook_catalog_feed_outputs_high_to_low_product_ids(): void
    {
        Setting::updateOrCreate(
            ['key' => 'catalog_base_product_id'],
            ['value' => '40109574718641534']
        );

        $category = Category::create([
            'name' => 'Perfumes',
            'slug' => 'perfumes',
            'is_active' => true,
        ]);

        // Product 1: Rank 1 in organizer
        $prod1 = Product::create([
            'name' => 'Top Product 1',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 1,
            'fb_product_id' => '40109574718641534',
        ]);

        // Product 2: Rank 2 in organizer
        $prod2 = Product::create([
            'name' => 'Second Product 2',
            'category_id' => $category->id,
            'price' => 1200,
            'stock' => 5,
            'is_active' => true,
            'sort_order' => 2,
            'fb_product_id' => '40109574718641533',
        ]);

        // Product 3: Rank 3 in organizer
        $prod3 = Product::create([
            'name' => 'Third Product 3',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 8,
            'is_active' => true,
            'sort_order' => 3,
            'fb_product_id' => '40109574718641532',
        ]);

        $response = $this->get('/facebook-catalog.xml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml; charset=utf-8');

        $content = $response->getContent();

        $this->assertStringContainsString('<g:id>40109574718641534</g:id>', $content);
        $this->assertStringContainsString('<g:id>40109574718641533</g:id>', $content);
        $this->assertStringContainsString('<g:id>40109574718641532</g:id>', $content);

        // Verify serial High-to-Low order in the XML
        $pos1 = strpos($content, '<g:id>40109574718641534</g:id>');
        $pos2 = strpos($content, '<g:id>40109574718641533</g:id>');
        $pos3 = strpos($content, '<g:id>40109574718641532</g:id>');

        $this->assertTrue($pos1 < $pos2, 'Product 1 (40109574718641534) must appear before Product 2 (40109574718641533)');
        $this->assertTrue($pos2 < $pos3, 'Product 2 (40109574718641533) must appear before Product 3 (40109574718641532)');
    }

    public function test_feed_falls_back_to_high_to_low_sequence_when_fb_product_id_is_empty(): void
    {
        Setting::updateOrCreate(
            ['key' => 'catalog_base_product_id'],
            ['value' => '40109574718641534']
        );

        $category = Category::create([
            'name' => 'Combos',
            'slug' => 'combos',
            'is_active' => true,
        ]);

        // Create 2 products without explicit fb_product_id
        $p1 = Product::create([
            'name' => 'Auto Combo 1',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $p2 = Product::create([
            'name' => 'Auto Combo 2',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $response = $this->get('/facebook-catalog.xml');
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringContainsString('<g:id>' . $p1->fb_product_id . '</g:id>', $content);
        $this->assertStringContainsString('<g:id>' . $p2->fb_product_id . '</g:id>', $content);
        $this->assertTrue((int)$p1->fb_product_id > (int)$p2->fb_product_id, 'First product must have higher Product ID than second');
    }

    public function test_organizer_update_order_saves_fb_product_ids(): void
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
            'fb_product_id' => '40109574718641534',
        ]);

        $p2 = Product::create([
            'name' => 'Combo 2',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 10,
            'is_active' => true,
            'sort_order' => 2,
            'fb_product_id' => '40109574718641533',
        ]);

        // Simulate reordering: Swap p1 and p2, giving p2 the top ID
        $user = \App\Models\User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($user)->postJson(route('admin.products.organizer.update-order'), [
            'scope' => 'all',
            'orders' => [
                ['id' => $p2->id, 'order' => 1, 'fb_product_id' => '40109574718641534'],
                ['id' => $p1->id, 'order' => 2, 'fb_product_id' => '40109574718641533'],
            ]
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertEquals(1, $p2->fresh()->sort_order);
        $this->assertEquals('40109574718641534', $p2->fresh()->fb_product_id);

        $this->assertEquals(2, $p1->fresh()->sort_order);
        $this->assertEquals('40109574718641533', $p1->fresh()->fb_product_id);
    }
}
