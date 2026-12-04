<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function createCategory(): Category
    {
        return Category::create([
            'name' => 'Perfumes',
            'slug' => 'perfumes',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_change_main_image_when_editing_product(): void
    {
        Storage::fake('public');

        $admin = $this->createAdmin();
        $category = $this->createCategory();

        $oldImagePath = UploadedFile::fake()->image('old.jpg', 400, 400)->store('products', 'public');

        $product = Product::create([
            'name' => 'Test Perfume',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 10,
            'image' => $oldImagePath,
            'is_active' => true,
        ]);

        $newImage = UploadedFile::fake()->image('new-photo.png', 800, 800)->size(3500); // > 2MB

        $response = $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'name' => 'Test Perfume Updated',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 10,
            'image' => $newImage,
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.products.index'));
        $response->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertNotEquals($oldImagePath, $product->image);
        Storage::disk('public')->assertMissing($oldImagePath);
        Storage::disk('public')->assertExists($product->image);
    }

    public function test_admin_can_add_and_remove_gallery_images_on_product_edit(): void
    {
        Storage::fake('public');

        $admin = $this->createAdmin();
        $category = $this->createCategory();

        $img1 = UploadedFile::fake()->image('g1.jpg')->store('products/gallery', 'public');
        $img2 = UploadedFile::fake()->image('g2.jpg')->store('products/gallery', 'public');

        $product = Product::create([
            'name' => 'Gallery Perfume',
            'category_id' => $category->id,
            'price' => 1200,
            'stock' => 5,
            'gallery' => [$img1, $img2],
            'is_active' => true,
        ]);

        $newGalleryImg = UploadedFile::fake()->image('g3.webp', 600, 600);

        $response = $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'name' => 'Gallery Perfume',
            'category_id' => $category->id,
            'price' => 1200,
            'stock' => 5,
            'remove_gallery' => [$img1],
            'gallery' => [$newGalleryImg],
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.products.index'));
        $response->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertCount(2, $product->gallery);
        $this->assertNotContains($img1, $product->gallery);
        $this->assertContains($img2, $product->gallery);

        Storage::disk('public')->assertMissing($img1);
        Storage::disk('public')->assertExists($img2);
        Storage::disk('public')->assertExists($product->gallery[1]);
    }

    public function test_edit_view_renders_validation_errors_for_invalid_image(): void
    {
        $admin = $this->createAdmin();
        $category = $this->createCategory();

        $product = Product::create([
            'name' => 'Error Display Test',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 5,
            'is_active' => true,
        ]);

        $invalidFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->actingAs($admin)
            ->from(route('admin.products.edit', $product))
            ->followingRedirects()
            ->put(route('admin.products.update', $product), [
                'name' => 'Error Display Test',
                'category_id' => $category->id,
                'price' => 1000,
                'stock' => 5,
                'image' => $invalidFile,
            ]);

        $response->assertStatus(200);
        $response->assertSee('Please fix the following errors');
        $response->assertSee('form-error');
    }
}
