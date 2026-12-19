<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ReviewScreenshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScreenshotReviewTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_upload_update_toggle_and_delete_global_screenshot_reviews(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $file1 = UploadedFile::fake()->image('shot1.jpg', 600, 800);
        $file2 = UploadedFile::fake()->image('shot2.png', 600, 800);

        $response = $this->actingAs($admin)->post(route('admin.screenshot-reviews.store'), [
            'screenshots' => [$file1, $file2],
            'caption' => 'WhatsApp Feedback',
        ]);

        $response->assertRedirect(route('admin.screenshot-reviews.index'));
        $response->assertSessionHasNoErrors();

        $shots = ReviewScreenshot::ordered()->get();
        $this->assertCount(2, $shots);
        $this->assertEquals('WhatsApp Feedback', $shots[0]->caption);
        Storage::disk('public')->assertExists($shots[0]->image);
        Storage::disk('public')->assertExists($shots[1]->image);

        // Update caption and sort_order
        $this->actingAs($admin)->put(route('admin.screenshot-reviews.update', $shots[0]), [
            'caption' => 'Verified Messenger Chat',
            'sort_order' => 10,
            'is_active' => '1',
        ])->assertRedirect(route('admin.screenshot-reviews.index'));

        $shots[0]->refresh();
        $this->assertEquals('Verified Messenger Chat', $shots[0]->caption);
        $this->assertEquals(10, $shots[0]->sort_order);

        // Toggle active -> false
        $this->actingAs($admin)
            ->post(route('admin.screenshot-reviews.toggle-active', $shots[0]))
            ->assertRedirect(route('admin.screenshot-reviews.index'));
        $this->assertFalse($shots[0]->fresh()->is_active);

        // Delete shot
        $deletedImagePath = $shots[1]->image;
        $this->actingAs($admin)
            ->delete(route('admin.screenshot-reviews.destroy', $shots[1]))
            ->assertRedirect(route('admin.screenshot-reviews.index'));

        $this->assertDatabaseMissing('review_screenshots', ['id' => $shots[1]->id]);
        Storage::disk('public')->assertMissing($deletedImagePath);
    }

    public function test_global_screenshot_reviews_appear_in_tab_grid_with_lightbox_on_every_product(): void
    {
        Storage::fake('public');

        $category = Category::create([
            'name' => 'Perfumes',
            'slug' => 'perfumes',
            'is_active' => true,
        ]);

        $productA = Product::create([
            'name' => 'Dior Sauvage',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 10,
            'is_active' => true,
        ]);

        $productB = Product::create([
            'name' => 'Creed Aventus',
            'category_id' => $category->id,
            'price' => 1800,
            'stock' => 10,
            'is_active' => true,
        ]);

        $activeShot1 = ReviewScreenshot::create([
            'image' => 'review-screenshots/active1.jpg',
            'caption' => 'Happy Customer 1',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $activeShot2 = ReviewScreenshot::create([
            'image' => 'review-screenshots/active2.jpg',
            'caption' => 'Happy Customer 2',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $hiddenShot = ReviewScreenshot::create([
            'image' => 'review-screenshots/hidden.jpg',
            'caption' => 'Hidden Screenshot',
            'sort_order' => 3,
            'is_active' => false,
        ]);

        foreach ([$productA, $productB] as $product) {
            $response = $this->get(route('product.show', $product->slug));
            $response->assertStatus(200);
            $response->assertSee('Screenshot Reviews (2)');
            $response->assertSee('id="tab-screenshots"', false);
            $response->assertSee('cyber-screenshots-grid', false);
            $response->assertSee('openScreenshotLightbox(0)', false);
            $response->assertSee('openScreenshotLightbox(1)', false);
            $response->assertSee('id="lightboxPrevBtn"', false);
            $response->assertSee('id="lightboxNextBtn"', false);
            $response->assertSee('review-screenshots/active1.jpg');
            $response->assertSee('review-screenshots/active2.jpg');
            $response->assertDontSee('review-screenshots/hidden.jpg');
            $response->assertSee('css/app.css?v=');
        }
    }

    public function test_clear_cache_url_clears_application_caches(): void
    {
        $response = $this->get('/clear-cache');

        $response->assertStatus(200);
        $response->assertSee('All caches cleared successfully!');
    }

    public function test_admin_can_bulk_deactivate_activate_and_delete_screenshot_reviews(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $path1 = UploadedFile::fake()->image('b1.jpg')->store('review-screenshots', 'public');
        $path2 = UploadedFile::fake()->image('b2.jpg')->store('review-screenshots', 'public');
        $path3 = UploadedFile::fake()->image('b3.jpg')->store('review-screenshots', 'public');

        $s1 = ReviewScreenshot::create(['image' => $path1, 'sort_order' => 1, 'is_active' => true]);
        $s2 = ReviewScreenshot::create(['image' => $path2, 'sort_order' => 2, 'is_active' => true]);
        $s3 = ReviewScreenshot::create(['image' => $path3, 'sort_order' => 3, 'is_active' => true]);

        // Bulk deactivate s1 and s2
        $this->actingAs($admin)->post(route('admin.screenshot-reviews.bulk-action'), [
            'action' => 'deactivate',
            'ids' => [$s1->id, $s2->id],
        ])->assertRedirect(route('admin.screenshot-reviews.index'));

        $this->assertFalse($s1->fresh()->is_active);
        $this->assertFalse($s2->fresh()->is_active);
        $this->assertTrue($s3->fresh()->is_active);

        // Bulk activate s1
        $this->actingAs($admin)->post(route('admin.screenshot-reviews.bulk-action'), [
            'action' => 'activate',
            'ids' => [$s1->id],
        ])->assertRedirect(route('admin.screenshot-reviews.index'));

        $this->assertTrue($s1->fresh()->is_active);

        // Bulk delete s2 and s3
        $this->actingAs($admin)->post(route('admin.screenshot-reviews.bulk-action'), [
            'action' => 'delete',
            'ids' => [$s2->id, $s3->id],
        ])->assertRedirect(route('admin.screenshot-reviews.index'));

        $this->assertDatabaseHas('review_screenshots', ['id' => $s1->id]);
        $this->assertDatabaseMissing('review_screenshots', ['id' => $s2->id]);
        $this->assertDatabaseMissing('review_screenshots', ['id' => $s3->id]);
        Storage::disk('public')->assertExists($path1);
        Storage::disk('public')->assertMissing($path2);
        Storage::disk('public')->assertMissing($path3);
    }

    public function test_admin_can_upload_large_batches_up_to_100_and_rejects_over_100(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $batch25 = [];
        for ($i = 0; $i < 25; $i++) {
            $batch25[] = UploadedFile::fake()->image("shot_{$i}.jpg", 200, 200);
        }

        $jsonResponse = $this->actingAs($admin)->postJson(route('admin.screenshot-reviews.store'), [
            'screenshots' => $batch25,
            'caption' => 'Batch 25',
        ]);

        $jsonResponse->assertStatus(200)->assertJson([
            'success' => true,
            'uploaded' => 25,
        ]);
        $this->assertEquals(25, ReviewScreenshot::count());

        // Over 100 images in a single request must fail validation
        $batch101 = [];
        for ($i = 0; $i < 101; $i++) {
            $batch101[] = UploadedFile::fake()->image("extra_{$i}.jpg", 50, 50);
        }

        $this->actingAs($admin)->postJson(route('admin.screenshot-reviews.store'), [
            'screenshots' => $batch101,
        ])->assertStatus(422)->assertJsonValidationErrors(['screenshots']);
    }

    public function test_admin_can_toggle_random_screenshot_order_for_product_pages(): void
    {
        $admin = $this->createAdmin();

        $category = Category::create([
            'name' => 'Perfumes',
            'slug' => 'perfumes',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Bleu de Chanel',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 10,
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 5; $i++) {
            ReviewScreenshot::create([
                'image' => "review-screenshots/shot_{$i}.jpg",
                'sort_order' => $i,
                'is_active' => true,
            ]);
        }

        // Turn ON random order
        $this->actingAs($admin)->post(route('admin.screenshot-reviews.toggle-random'), [
            'enabled' => '1',
        ])->assertRedirect(route('admin.screenshot-reviews.index'));

        $this->assertEquals('1', \App\Models\Setting::get('screenshot_reviews_random_order'));

        $this->get(route('product.show', $product->slug))
            ->assertStatus(200)
            ->assertSee('Screenshot Reviews (5)');

        // Turn OFF random order -> strictly follows sort_order 1..5
        $this->actingAs($admin)->post(route('admin.screenshot-reviews.toggle-random'), [
            'enabled' => '0',
        ])->assertRedirect(route('admin.screenshot-reviews.index'));

        $this->assertEquals('0', \App\Models\Setting::get('screenshot_reviews_random_order'));

        $orderedContent = $this->get(route('product.show', $product->slug))
            ->assertStatus(200)
            ->getContent();

        $pos1 = strpos($orderedContent, 'review-screenshots/shot_1.jpg');
        $pos5 = strpos($orderedContent, 'review-screenshots/shot_5.jpg');
        $this->assertTrue($pos1 !== false && $pos5 !== false && $pos1 < $pos5);
    }
}
