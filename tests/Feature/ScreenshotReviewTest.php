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
}
