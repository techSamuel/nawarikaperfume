<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\SocialHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SocialMediaLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_admin_can_save_and_sanitize_social_links_and_storefront_displays_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // When no social links are configured, storefront hides the social block cleanly
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('social-links-block', false);

        // Admin views Contact & Social tab
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'contact']))
            ->assertOk()
            ->assertSee('Social Media Links')
            ->assertSee('social_facebook')
            ->assertSee('social_instagram')
            ->assertSee('social_tiktok')
            ->assertSee('social_youtube');

        // Admin saves Facebook (bare URL), Instagram, TikTok, YouTube, and an unsafe XSS link (should be stripped)
        $this->actingAs($admin)
            ->post(route('admin.settings.store'), [
                'current_tab' => 'contact',
                'contact_email' => 'care@nawarika.store',
                'contact_phone' => '+8801700000000',
                'social_facebook' => 'facebook.com/nawarika.store',
                'social_instagram' => 'https://www.instagram.com/nawarika.store',
                'social_tiktok' => 'https://www.tiktok.com/@nawarika',
                'social_youtube' => 'https://www.youtube.com/@nawarika',
                'social_x' => 'javascript:alert(1)',
                'social_pinterest' => '',
            ])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'contact']));

        $this->assertSame('https://facebook.com/nawarika.store', Setting::where('key', 'social_facebook')->value('value'));
        $this->assertSame('https://www.instagram.com/nawarika.store', Setting::where('key', 'social_instagram')->value('value'));
        $this->assertSame('https://www.tiktok.com/@nawarika', Setting::where('key', 'social_tiktok')->value('value'));
        $this->assertSame('https://www.youtube.com/@nawarika', Setting::where('key', 'social_youtube')->value('value'));
        $this->assertSame('', (string) Setting::where('key', 'social_x')->value('value'));

        // Storefront Home renders Footer & Mobile Menu social icons + Organization JSON-LD sameAs
        $home = $this->get(route('home'))
            ->assertOk()
            ->assertSee('social-variant-footer', false)
            ->assertSee('social-variant-compact', false)
            ->assertSee('https://facebook.com/nawarika.store', false)
            ->assertSee('https://www.instagram.com/nawarika.store', false)
            ->assertSee('https://www.tiktok.com/@nawarika', false)
            ->assertSee('https://www.youtube.com/@nawarika', false)
            ->assertSee('"sameAs"', false)
            ->assertDontSee('javascript:alert(1)', false)
            ->assertDontSee('social-brand-pinterest', false)
            ->assertDontSee('social-brand-x', false);

        // Contact Us page renders branded pill buttons
        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('social-variant-pills', false)
            ->assertSee('Facebook')
            ->assertSee('Instagram')
            ->assertSee('TikTok')
            ->assertSee('YouTube');

        // Helper unit sanity checks
        $this->assertSame('', SocialHelper::sanitizeUrl('data:text/html,<script>alert(1)</script>'));
        $this->assertSame('https://t.me/nawarika', SocialHelper::sanitizeUrl('t.me/nawarika'));
    }
}
