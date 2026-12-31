<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\PopupBanner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PopupBannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_seeds_storefront_and_dedicated_offers_page_popups_with_ai_images(): void
    {
        $this->assertGreaterThanOrEqual(2, PopupBanner::count());

        $storefrontPopup = PopupBanner::where('pages', 'all_except_offers')->first();
        $offersPagePopup = PopupBanner::where('pages', 'offers_only')->first();

        $this->assertNotNull($storefrontPopup);
        $this->assertNotNull($offersPagePopup);
        $this->assertTrue($storefrontPopup->is_active);
        $this->assertTrue($offersPagePopup->is_active);

        // Homepage renders Storefront Offers Popup with AI Image #1 (and NOT Offers-only Popup #2)
        $this->get('/')
            ->assertOk()
            ->assertSee('id="nawarikaPopupBanner_' . $storefrontPopup->id . '"', false)
            ->assertDontSee('id="nawarikaPopupBanner_' . $offersPagePopup->id . '"', false)
            ->assertSee('images/offers-popup-ai.webp', false)
            ->assertSee('Exclusive Perfume Offers &amp; Promo Deals!', false)
            ->assertSee(route('offers.index'), false);

        // Offers page renders dedicated Offers Page Popup with bespoke AI Image #2 (EN & BN)
        $this->get(route('offers.index'))
            ->assertOk()
            ->assertSee('id="nawarikaPopupBanner_' . $offersPagePopup->id . '"', false)
            ->assertDontSee('id="nawarikaPopupBanner_' . $storefrontPopup->id . '"', false)
            ->assertSee('images/offers-page-popup-ai.webp', false)
            ->assertSee('Build Your Custom Deal &amp; Unlock Promo Codes!', false)
            ->assertSee('#special-offers', false)
            ->assertSee('#promo-codes', false);

        $this->withSession(['app_locale' => 'bn'])
            ->get(route('offers.index'))
            ->assertOk()
            ->assertSee('নিজের পছন্দমতো অফার সাজান ও প্রোমো কোড নিন!');

        // Never renders on Cart or Login
        $this->get('/cart')->assertOk()->assertDontSee('class="nawarika-popup-overlay"', false);
        $this->get('/login')->assertOk()->assertDontSee('class="nawarika-popup-overlay"', false);
    }

    public function test_admin_can_create_multiple_popups_upload_webp_toggle_individually_edit_and_delete(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $coupon = Coupon::create([
            'code' => 'EID75',
            'type' => 'fixed',
            'value' => 75,
            'min_order_amount' => 800,
            'is_active' => true,
        ]);

        // Admin Popup tab lists seeded popups & promo codes & live preview
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'popup']))
            ->assertOk()
            ->assertSee('Popup Banners')
            ->assertSee('Storefront Special Offers Popup')
            ->assertSee('Offers Page VIP Welcome Popup')
            ->assertSee('Close Only on Cross (×) Button')
            ->assertSee('Live Storefront Preview')
            ->assertSee('EID75');

        // Create a 3rd popup targeting Homepage with promo code & custom WebP upload
        $payload = [
            'name' => 'Homepage Flash Promo Popup',
            'is_active' => '1',
            'sort_order' => '5',
            'use_ai_image' => '1',
            'ai_image_path' => PopupBanner::AI_IMAGE_STOREFRONT_OFFERS,
            'coupon_id' => (string) $coupon->id,
            'badge' => '',
            'title' => '',
            'text' => '',
            'show_button' => '1',
            'button_text' => 'Claim Discount →',
            'button_url' => '/offers',
            'show_secondary_button' => '0',
            'delay_seconds' => '2',
            'frequency' => 'once_session',
            'pages' => 'home_only',
            'close_only_cross' => '1',
        ];

        $tmpFile = null;
        if (function_exists('imagewebp') && function_exists('imagecreatetruecolor')) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'pop_') . '.png';
            $im = imagecreatetruecolor(800, 600);
            $col = imagecolorallocate($im, 16, 185, 129);
            imagefill($im, 0, 0, $col);
            imagepng($im, $tmpFile);
            imagedestroy($im);
            $payload['image'] = new UploadedFile($tmpFile, 'offer.png', 'image/png', null, true);
        }

        $this->actingAs($admin)
            ->post(route('admin.popup-banners.store'), $payload)
            ->assertRedirect(route('admin.settings.index', ['tab' => 'popup']));

        $created = PopupBanner::where('name', 'Homepage Flash Promo Popup')->firstOrFail();
        $this->assertTrue($created->is_active);
        $this->assertSame($coupon->id, $created->coupon_id);

        // Multiple active popups matching Homepage BOTH render in queue!
        $homeRes = $this->get('/');
        $homeRes->assertOk();
        $homeRes->assertSee('id="nawarikaPopupBanner_' . $created->id . '"', false);
        $homeRes->assertSee('EID75');
        $homeRes->assertSee('Unlock ৳75 OFF on Your Order!');
        $homeRes->assertSee('Exclusive Perfume Offers &amp; Promo Deals!', false);

        // Toggle ONLY the newly created popup to Inactive -> hidden while other active popup stays visible
        $this->actingAs($admin)
            ->patch(route('admin.popup-banners.toggle', $created))
            ->assertRedirect(route('admin.settings.index', ['tab' => 'popup']));
        $this->assertFalse($created->fresh()->is_active);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="nawarikaPopupBanner_' . $created->id . '"', false)
            ->assertSee('Exclusive Perfume Offers &amp; Promo Deals!', false);

        // Edit popup & remove uploaded image & set close_only_cross = false
        if ($tmpFile) {
            $storedPath = $created->image;
            $this->assertStringEndsWith('.webp', (string) $storedPath);
            Storage::disk('public')->assertExists($storedPath);
            @unlink($tmpFile);

            $this->actingAs($admin)
                ->put(route('admin.popup-banners.update', $created), [
                    'name' => 'Homepage Flash Promo Popup Edited',
                    'is_active' => '1',
                    'sort_order' => '5',
                    'remove_image' => '1',
                    'use_ai_image' => '0',
                    'show_button' => '0',
                    'title' => 'Midnight Text Popup',
                    'text' => 'Free delivery tonight!',
                    'pages' => 'home_only',
                    'close_only_cross' => '0',
                ])
                ->assertRedirect(route('admin.settings.index', ['tab' => 'popup']));

            $created->refresh();
            $this->assertNull($created->image);
            Storage::disk('public')->assertMissing($storedPath);
            $this->assertFalse($created->close_only_cross);

            $this->get('/')
                ->assertOk()
                ->assertSee('data-close-only-cross="0"', false)
                ->assertSee('Midnight Text Popup');
        }

        // Delete popup cleanly
        $this->actingAs($admin)
            ->delete(route('admin.popup-banners.destroy', $created))
            ->assertRedirect(route('admin.settings.index', ['tab' => 'popup']));
        $this->assertDatabaseMissing('popup_banners', ['id' => $created->id]);
    }

    public function test_image_only_poster_mode_and_deactivating_all_popups_hides_modal_completely(): void
    {
        PopupBanner::query()->update(['is_active' => false]);
        Cache::forget('active_popup_banners_v1');

        // When all popups are inactive -> nothing renders on Home or Offers
        $this->get('/')->assertOk()->assertDontSee('class="nawarika-popup-overlay"', false);
        $this->get(route('offers.index'))->assertOk()->assertDontSee('class="nawarika-popup-overlay"', false);

        // Activate a pure Image-Only poster popup (custom image, no text, no coupon, button OFF)
        $poster = PopupBanner::create([
            'name' => 'Pure Poster Popup',
            'is_active' => true,
            'image' => 'settings/promo-poster.webp',
            'use_ai_image' => false,
            'show_button' => false,
            'show_secondary_button' => false,
            'pages' => 'home_only',
            'close_only_cross' => true,
            'version' => '2',
        ]);
        Cache::forget('active_popup_banners_v1');

        $this->get('/')
            ->assertOk()
            ->assertSee('id="nawarikaPopupBanner_' . $poster->id . '"', false)
            ->assertSee('settings/promo-poster.webp', false)
            ->assertDontSee('class="nawarika-popup-body"', false);

        // Not shown on /shop because pages=home_only
        $this->get('/shop')->assertOk()->assertDontSee('class="nawarika-popup-overlay"', false);
    }
}
