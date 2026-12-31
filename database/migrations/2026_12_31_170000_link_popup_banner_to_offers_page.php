<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        $now = now();
        $upsert = function (string $key, string $value) use ($now): void {
            $exists = DB::table('settings')->where('key', $key)->exists();
            if ($exists) {
                DB::table('settings')->where('key', $key)->update(['value' => $value, 'updated_at' => $now]);
            } else {
                DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
            }
        };

        // Enable & link the Popup Banner directly to the Special Offers page with the built-in AI banner image
        $upsert('popup_banner_enabled', '1');
        $upsert('popup_banner_use_ai_image', '1');
        $upsert('popup_banner_show_button', '1');
        $upsert('popup_banner_show_secondary_button', '1');

        $curUrl = trim((string) DB::table('settings')->where('key', 'popup_banner_button_url')->value('value'));
        if ($curUrl === '' || $curUrl === '/custom-combo' || $curUrl === '/shop') {
            $upsert('popup_banner_button_url', '/offers');
        }

        $curSecUrl = trim((string) DB::table('settings')->where('key', 'popup_banner_secondary_button_url')->value('value'));
        if ($curSecUrl === '') {
            $upsert('popup_banner_secondary_button_url', '/offers#promo-codes');
        }

        if (!DB::table('settings')->where('key', 'popup_banner_close_only_cross')->exists()) {
            $upsert('popup_banner_close_only_cross', '1');
        }

        $upsert('popup_banner_version', (string) time());
        Cache::forget('site_settings');
    }

    public function down(): void
    {
        // Keep existing user settings intact on rollback
    }
};
