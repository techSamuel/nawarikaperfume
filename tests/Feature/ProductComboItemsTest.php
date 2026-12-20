<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductComboItemsTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_attach_multiple_single_perfumes_on_create_and_edit_and_storefront_renders_gallery_and_links(): void
    {
        $admin = $this->createAdmin();

        $comboCat = Category::create(['name' => 'Combo Packs', 'slug' => 'combo-packs', 'is_active' => true]);
        $cat6ml = Category::create(['name' => '6ml', 'slug' => '6ml-test', 'is_active' => true]);
        $cat15ml = Category::create(['name' => '15ml', 'slug' => '15ml-test', 'is_active' => true]);

        $singleA = Product::create([
            'category_id' => $cat6ml->id,
            'name' => 'Combo Single Sauvage 6ml',
            'slug' => 'combo-single-sauvage-6ml',
            'price' => 199,
            'stock' => 50,
            'image' => 'products/test-sauvage-6ml.jpg',
            'is_active' => true,
        ]);

        $singleB = Product::create([
            'category_id' => $cat15ml->id,
            'name' => 'Combo Single Aventus 15ml',
            'slug' => 'combo-single-aventus-15ml',
            'price' => 349,
            'stock' => 50,
            'image' => 'products/test-aventus-15ml.jpg',
            'is_active' => true,
        ]);

        // 1. Create view renders the selector box
        $this->actingAs($admin)->get(route('admin.products.create'))
            ->assertStatus(200)
            ->assertSee('Included Single Perfumes')
            ->assertSee('Combo Single Sauvage 6ml')
            ->assertSee('Combo Single Aventus 15ml');

        // 2. Store a combo product with both single perfumes (qty 2 for A, qty 1 for B)
        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Signature Duo Perfume Combo',
            'category_id' => $comboCat->id,
            'price' => 499,
            'stock' => 20,
            'is_active' => '1',
            'combo_item_ids' => [$singleA->id, $singleB->id],
            'combo_item_qty' => [
                $singleA->id => 2,
                $singleB->id => 1,
            ],
        ])->assertRedirect(route('admin.products.index'));

        $combo = Product::where('name', 'Signature Duo Perfume Combo')->firstOrFail();
        $combo->load('comboItems');
        $this->assertCount(2, $combo->comboItems);

        // 3. Storefront shows included perfume photos as additional gallery images and side-by-side linked cards
        $res = $this->get(route('product.show', $combo->slug));
        $res->assertStatus(200);
        $res->assertSee('Included Perfumes in This Combo (3 pcs)');
        $res->assertSee('products/test-sauvage-6ml.jpg');
        $res->assertSee('products/test-aventus-15ml.jpg');
        $res->assertSee(route('product.show', $singleA->slug));
        $res->assertSee(route('product.show', $singleB->slug));
        $res->assertSee('Combo Single Sauvage 6ml');
        $res->assertSee('Combo Single Aventus 15ml');
        $res->assertSee('6ml');
        $res->assertSee('15ml');
        $res->assertSee('×2');

        // 4. Edit product: keep only singleB and verify self-reference is ignored
        $this->actingAs($admin)->put(route('admin.products.update', $combo), [
            'name' => 'Signature Duo Perfume Combo',
            'category_id' => $comboCat->id,
            'price' => 499,
            'stock' => 20,
            'is_active' => '1',
            'combo_item_ids' => [$combo->id, $singleB->id],
            'combo_item_qty' => [
                $singleB->id => 3,
            ],
        ])->assertRedirect(route('admin.products.index'));

        $combo->refresh()->load('comboItems');
        $this->assertCount(1, $combo->comboItems);
        $this->assertEquals($singleB->id, $combo->comboItems->first()->id);
        $this->assertEquals(3, (int) $combo->comboItems->first()->pivot->quantity);

        // 5. Regular single product without linked combo items does not show the section
        $this->get(route('product.show', $singleA->slug))
            ->assertStatus(200)
            ->assertDontSee('Included Perfumes in This Combo');
    }
}
