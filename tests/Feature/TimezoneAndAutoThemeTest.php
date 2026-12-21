<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\ThemeHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TimezoneAndAutoThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_and_database_timezone_default_to_bangladesh_gmt_plus_6(): void
    {
        $this->assertSame('Asia/Dhaka', config('app.timezone'));
        $this->assertSame('Asia/Dhaka', date_default_timezone_get());
        $this->assertSame('+06:00', now()->format('P'));
        $this->assertSame('+06:00', config('database.connections.mysql.timezone'));
        $this->assertSame('+06:00', config('database.connections.mariadb.timezone'));
    }

    public function test_theme_helper_resolves_auto_theme_by_bangladesh_day_and_night_hours(): void
    {
        // 04:30 UTC == 10:30 AM BD Time -> Light
        $bdMorning = Carbon::create(2026, 12, 21, 4, 30, 0, 'UTC');
        $this->assertSame('light', ThemeHelper::resolve('auto', 6, 18, $bdMorning));

        // 15:00 UTC == 09:00 PM BD Time -> Dark
        $bdNight = Carbon::create(2026, 12, 21, 15, 0, 0, 'UTC');
        $this->assertSame('dark', ThemeHelper::resolve('auto', 6, 18, $bdNight));

        // Boundary: 06:00 AM BD -> Light; 06:00 PM BD -> Dark
        $bdDawn = Carbon::create(2026, 12, 21, 6, 0, 0, 'Asia/Dhaka');
        $bdDusk = Carbon::create(2026, 12, 21, 18, 0, 0, 'Asia/Dhaka');
        $this->assertSame('light', ThemeHelper::resolve('auto', 6, 18, $bdDawn));
        $this->assertSame('dark', ThemeHelper::resolve('auto', 6, 18, $bdDusk));

        // Custom schedule: Light 07:00 - 19:00 -> 06:30 AM BD is Dark, 06:30 PM BD is Light
        $this->assertSame('dark', ThemeHelper::resolve('auto', 7, 19, Carbon::create(2026, 12, 21, 6, 30, 0, 'Asia/Dhaka')));
        $this->assertSame('light', ThemeHelper::resolve('auto', 7, 19, Carbon::create(2026, 12, 21, 18, 30, 0, 'Asia/Dhaka')));

        // Explicit modes override time
        $this->assertSame('dark', ThemeHelper::resolve('dark', 6, 18, $bdMorning));
        $this->assertSame('light', ThemeHelper::resolve('light', 6, 18, $bdNight));
    }

    public function test_admin_settings_and_storefront_render_bd_time_auto_theme_mode(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $admin = User::factory()->create(['role' => 'admin']);

        // Save auto theme settings via Admin Settings controller
        $this->actingAs($admin)->post(route('admin.settings.store'), [
            'current_tab' => 'general',
            'theme_mode' => 'auto',
            'admin_theme_mode' => 'auto',
            'theme_light_start_hour' => '6',
            'theme_dark_start_hour' => '18',
        ])->assertRedirect(route('admin.settings.index', ['tab' => 'general']));

        $this->assertSame('auto', Setting::get('theme_mode'));
        $this->assertSame('auto', Setting::get('admin_theme_mode'));
        $this->assertSame('6', (string) Setting::get('theme_light_start_hour'));
        $this->assertSame('18', (string) Setting::get('theme_dark_start_hour'));

        // Travel to BD Daytime (11:00 AM Asia/Dhaka) -> both storefront & admin resolve to light
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 11, 0, 0, 'Asia/Dhaka'));
        Cache::forget('site_settings');

        $homeDay = $this->get(route('home'));
        $homeDay->assertOk();
        $homeDay->assertSee('data-theme="light" data-theme-mode="auto"', false);
        $homeDay->assertSee('id="themeToggle"', false);

        $adminDay = $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'general']));
        $adminDay->assertOk();
        $adminDay->assertSee('data-theme="light" data-theme-mode="auto"', false);
        $adminDay->assertSee('id="adminThemeToggle"', false);
        $adminDay->assertSee('Auto Theme Schedule (Bangladesh Time, GMT+6)');

        // Travel to BD Nighttime (09:00 PM Asia/Dhaka) -> both storefront & admin resolve to dark
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 21, 0, 0, 'Asia/Dhaka'));
        Cache::forget('site_settings');

        $homeNight = $this->get(route('home'));
        $homeNight->assertOk();
        $homeNight->assertSee('data-theme="dark" data-theme-mode="auto"', false);

        $adminNight = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminNight->assertOk();
        $adminNight->assertSee('data-theme="dark" data-theme-mode="auto"', false);

        Carbon::setTestNow();
    }
}
