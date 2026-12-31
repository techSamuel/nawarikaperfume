<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PopupBannerTest extends TestCase
{
    use RefreshDatabase;

    private function setSetting(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public function test_admin_popup_tab_saves_settings_uploads_webp_and_removes_image(): void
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

        // Admin Popup tab lists existing promo codes & live preview
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'popup']))
            ->assertOk()
            ->assertSee('Popup Banner Settings')
            ->assertSee('Close Only on Cross (×) Button')
            ->assertSee('Live Storefront Preview')
            ->assertSee('EID75');

        $payload = [
            'current_tab' => 'popup',
            'popup_banner_enabled' => '1',
            'popup_banner_coupon_id' => (string) $coupon->id,
            'popup_banner_badge' => '',
            'popup_banner_title' => '',
            'popup_banner_text' => '',
            'popup_banner_show_button' => '1',
            'popup_banner_button_text' => 'Claim Discount →',
            'popup_banner_button_url' => '/custom-combo',
            'popup_banner_delay_seconds' => '2',
            'popup_banner_frequency' => 'once_session',
            'popup_banner_pages' => 'all',
        ];

        $tmpFile = null;
        if (function_exists('imagewebp') && function_exists('imagecreatetruecolor')) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'pop_') . '.png';
            $im = imagecreatetruecolor(800, 600);
            $col = imagecolorallocate($im, 16, 185, 129);
            imagefill($im, 0, 0, $col);
            imagepng($im, $tmpFile);
            imagedestroy($im);
            $payload['popup_banner_image'] = new UploadedFile($tmpFile, 'offer.png', 'image/png', null, true);
        }

        $this->actingAs($admin)
            ->post(route('admin.settings.store'), $payload)
            ->assertRedirect(route('admin.settings.index', ['tab' => 'popup']));

        $this->assertSame('1', Setting::get('popup_banner_enabled'));
        $this->assertSame((string) $coupon->id, Setting::get('popup_banner_coupon_id'));
        $this->assertNotEmpty(Setting::get('popup_banner_version'));

        if ($tmpFile) {
            $storedPath = Setting::get('popup_banner_image');
            $this->assertStringEndsWith('.webp', (string) $storedPath);
            Storage::disk('public')->assertExists($storedPath);
            @unlink($tmpFile);

            // Removing image clears setting and deletes file
            $this->actingAs($admin)->post(route('admin.settings.store'), [
                'current_tab' => 'popup',
                'popup_banner_enabled' => '1',
                'remove_popup_banner_image' => '1',
            ])->assertRedirect();

            $this->assertSame('', (string) Setting::get('popup_banner_image'));
            Storage::disk('public')->assertMissing($storedPath);
        }
    }

    public function test_popup_banner_supports_auto_design_promo_only_image_only_custom_text_and_exclusions(): void
    {
        // 1. Disabled by default -> not rendered on storefront
        $this->setSetting('popup_banner_enabled', '0');
        Cache::flush();
        $this->get('/')->assertOk()->assertDontSee('id="nawarikaPopupBanner"', false);

        // 2. Enabled with NO image, NO text, NO promo -> auto-applies default luxury design copy (EN & BN)
        $this->setSetting('popup_banner_enabled', '1');
        $this->setSetting('popup_banner_image', '');
        $this->setSetting('popup_banner_badge', '');
        $this->setSetting('popup_banner_title', '');
        $this->setSetting('popup_banner_text', '');
        $this->setSetting('popup_banner_coupon_id', '');
        $this->setSetting('popup_banner_show_button', '1');
        $this->setSetting('popup_banner_pages', 'all');
        Cache::flush();

        $this->get('/')
            ->assertOk()
            ->assertSee('id="nawarikaPopupBanner"', false)
            ->assertSee('data-close-only-cross="1"', false)
            ->assertSee('images/offers-popup-ai.webp', false)
            ->assertSee('Exclusive Perfume Offers &amp; Promo Deals!', false)
            ->assertSee('Explore Special Offers')
            ->assertSee(route('offers.index'), false)
            ->assertSee('View Promo Codes');

        // Popup does not interrupt the /offers page itself
        $this->get('/offers')->assertOk()->assertDontSee('id="nawarikaPopupBanner"', false);

        // Turning Close Only on Cross OFF sets data-close-only-cross="0"
        $this->setSetting('popup_banner_close_only_cross', '0');
        Cache::flush();
        $this->get('/')
            ->assertOk()
            ->assertSee('data-close-only-cross="0"', false);
        $this->setSetting('popup_banner_close_only_cross', '1');
        Cache::flush();

        // Bangla locale auto-design text
        $this->withSession(['app_locale' => 'bn'])->get('/')
            ->assertOk()
            ->assertSee('স্পেশাল পারফিউম অফার — অগ্রিম ৳০!');

        // Never renders on Cart or Login even when pages=all
        $this->get('/cart')->assertOk()->assertDontSee('id="nawarikaPopupBanner"', false);
        $this->get('/login')->assertOk()->assertDontSee('id="nawarikaPopupBanner"', false);

        // 3. Existing active Promo Code ONLY (no image, no custom text) -> auto promo headline + 1-click copy ticket
        $coupon = Coupon::create([
            'code' => 'POP75',
            'type' => 'fixed',
            'value' => 75,
            'min_order_amount' => 850,
            'is_active' => true,
        ]);
        $this->setSetting('popup_banner_coupon_id', (string) $coupon->id);
        Cache::flush();

        $this->withSession(['app_locale' => 'en'])->get('/')
            ->assertOk()
            ->assertSee('Unlock ৳75 OFF on Your Order!')
            ->assertSee('POP75')
            ->assertSee('Min order ৳850')
            ->assertSee('nawarikaCopyPopupCoupon', false);

        // 4. Paused/inactive coupon is gracefully hidden
        $coupon->update(['is_active' => false]);
        Cache::flush();
        $this->withSession(['app_locale' => 'en'])->get('/')
            ->assertOk()
            ->assertDontSee('POP75')
            ->assertSee('Exclusive Perfume Offers &amp; Promo Deals!', false);

        // 5. Image-ONLY mode (custom image uploaded, no text, no promo, button OFF) -> poster only, no text body or CTA
        $this->setSetting('popup_banner_coupon_id', '');
        $this->setSetting('popup_banner_image', 'settings/promo-poster.webp');
        $this->setSetting('popup_banner_show_button', '0');
        Cache::flush();

        $this->get('/')
            ->assertOk()
            ->assertSee('settings/promo-poster.webp', false)
            ->assertDontSee('class="nawarika-popup-body"', false)
            ->assertDontSee('Explore Special Offers');

        // 6. Custom text WITHOUT image and WITHOUT button + home_only targeting
        $this->setSetting('popup_banner_image', '');
        $this->setSetting('popup_banner_title', 'Midnight Flash Deal');
        $this->setSetting('popup_banner_text', 'Free delivery on every combo tonight!');
        $this->setSetting('popup_banner_show_button', '0');
        $this->setSetting('popup_banner_pages', 'home_only');
        Cache::flush();

        $this->get('/')
            ->assertOk()
            ->assertSee('Midnight Flash Deal')
            ->assertSee('Free delivery on every combo tonight!')
            ->assertDontSee('nawarikaPopupCtaClick()', false);

        $this->get('/shop')
            ->assertOk()
            ->assertDontSee('id="nawarikaPopupBanner"', false);
    }
}
