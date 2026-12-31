<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\FontHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WebsiteFontsAndOffersHeroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_font_helper_defaults_and_sanitizes_unknown_fonts(): void
    {
        $def = FontHelper::fromSettings([]);
        $this->assertSame('Outfit', $def['english']);
        $this->assertSame('Hind Siliguri', $def['bangla']);
        $this->assertSame('same', $def['heading']);
        $this->assertStringContainsString('family=Outfit', $def['google_url']);
        $this->assertStringContainsString('family=Hind+Siliguri', $def['google_url']);

        $bad = FontHelper::fromSettings([
            'font_english' => "EvilFont'; color:red;",
            'font_bangla' => 'UnknownBangla',
            'font_heading' => '<script>',
        ]);
        $this->assertSame('Outfit', $bad['english']);
        $this->assertSame('Hind Siliguri', $bad['bangla']);
        $this->assertSame('same', $bad['heading']);
    }

    public function test_admin_can_select_and_apply_bangla_and_english_fonts_across_storefront(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Admin Settings General tab displays font selectors and live preview
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'general']))
            ->assertOk()
            ->assertSee('Website Fonts (Bangla &amp; English)', false)
            ->assertSee('name="font_bangla"', false)
            ->assertSee('name="font_english"', false)
            ->assertSee('name="font_heading"', false)
            ->assertSee('adminFontLivePreview', false)
            ->assertSee('Anek Bangla')
            ->assertSee('Tiro Bangla')
            ->assertSee('Plus Jakarta Sans')
            ->assertSee('Cormorant Garamond');

        // Save new curated Bangla + English + Heading fonts
        $this->actingAs($admin)
            ->post(route('admin.settings.store'), [
                'current_tab' => 'general',
                'site_name' => 'Nawarika',
                'font_bangla' => 'Anek Bangla',
                'font_english' => 'Plus Jakarta Sans',
                'font_heading' => 'Playfair Display',
            ])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'general']));

        $this->assertSame('Anek Bangla', Setting::where('key', 'font_bangla')->value('value'));
        $this->assertSame('Plus Jakarta Sans', Setting::where('key', 'font_english')->value('value'));
        $this->assertSame('Playfair Display', Setting::where('key', 'font_heading')->value('value'));

        // Storefront & Offers page load selected Google Fonts and apply CSS variables
        $this->get(route('offers.index'))
            ->assertOk()
            ->assertSee('family=Plus+Jakarta+Sans', false)
            ->assertSee('family=Anek+Bangla', false)
            ->assertSee('family=Playfair+Display', false)
            ->assertSee("'Plus Jakarta Sans', 'Anek Bangla'", false)
            ->assertSee("'Anek Bangla', 'Plus Jakarta Sans'", false)
            ->assertSee("'Playfair Display', 'Anek Bangla'", false)
            ->assertSee('offers-hero-accent-line', false)
            ->assertSee('offers-trust-strip', false);

        // Auth layout also uses the Admin-selected fonts (for guests)
        auth()->logout();
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('family=Plus+Jakarta+Sans', false)
            ->assertSee('family=Anek+Bangla', false);
    }

    public function test_offers_hero_css_offsets_fixed_navbar_height(): void
    {
        $css = file_get_contents(public_path('css/app.css'));
        $this->assertIsString($css);
        $this->assertMatchesRegularExpression('/\.offers-page-hero\s*\{[^}]*padding:\s*calc\(var\(--header-height\)\s*\+/s', $css);
        $this->assertStringContainsString('scroll-margin-top: calc(var(--header-height)', $css);
    }
}
