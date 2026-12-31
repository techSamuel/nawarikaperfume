<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('popup_banners')) {
            Schema::create('popup_banners', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->string('image')->nullable();
                $table->boolean('use_ai_image')->default(true);
                $table->string('ai_image_path', 255)->nullable();
                $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
                $table->string('badge', 120)->nullable();
                $table->string('title', 200)->nullable();
                $table->text('text')->nullable();
                $table->boolean('show_button')->default(true);
                $table->string('button_text', 120)->nullable();
                $table->string('button_url', 255)->nullable();
                $table->boolean('show_secondary_button')->default(true);
                $table->string('secondary_button_text', 120)->nullable();
                $table->string('secondary_button_url', 255)->nullable();
                $table->unsignedSmallInteger('delay_seconds')->default(3);
                $table->string('frequency', 30)->default('once_session');
                $table->string('pages', 40)->default('all_except_offers');
                $table->boolean('close_only_cross')->default(true);
                $table->string('version', 40)->default('1');
                $table->timestamps();

                $table->index(['is_active', 'sort_order']);
            });
        }

        // Seed default storefront Offers Popup + dedicated Offers Page Popup if table is empty
        if (Schema::hasTable('popup_banners') && DB::table('popup_banners')->count() === 0) {
            $settings = Schema::hasTable('settings')
                ? DB::table('settings')->pluck('value', 'key')->toArray()
                : [];

            $existingCouponId = !empty($settings['popup_banner_coupon_id']) ? (int) $settings['popup_banner_coupon_id'] : null;
            if ($existingCouponId && (!Schema::hasTable('coupons') || !DB::table('coupons')->where('id', $existingCouponId)->exists())) {
                $existingCouponId = null;
            }

            $now = now();
            $ver = (string) time();

            // 1. Storefront-wide Special Offers Popup (links shoppers to /offers)
            DB::table('popup_banners')->insert([
                'name' => 'Storefront Special Offers Popup',
                'is_active' => ($settings['popup_banner_enabled'] ?? '1') === '1',
                'sort_order' => 1,
                'image' => trim((string) ($settings['popup_banner_image'] ?? '')) ?: null,
                'use_ai_image' => ($settings['popup_banner_use_ai_image'] ?? '1') === '1',
                'ai_image_path' => 'images/offers-popup-ai.webp',
                'coupon_id' => $existingCouponId,
                'badge' => trim((string) ($settings['popup_banner_badge'] ?? '')) ?: null,
                'title' => trim((string) ($settings['popup_banner_title'] ?? '')) ?: null,
                'text' => trim((string) ($settings['popup_banner_text'] ?? '')) ?: null,
                'show_button' => ($settings['popup_banner_show_button'] ?? '1') === '1',
                'button_text' => trim((string) ($settings['popup_banner_button_text'] ?? '')) ?: null,
                'button_url' => trim((string) ($settings['popup_banner_button_url'] ?? '')) ?: '/offers',
                'show_secondary_button' => ($settings['popup_banner_show_secondary_button'] ?? '1') === '1',
                'secondary_button_text' => trim((string) ($settings['popup_banner_secondary_button_text'] ?? '')) ?: null,
                'secondary_button_url' => trim((string) ($settings['popup_banner_secondary_button_url'] ?? '')) ?: '/offers#promo-codes',
                'delay_seconds' => max(0, min(30, (int) ($settings['popup_banner_delay_seconds'] ?? 3))),
                'frequency' => (string) ($settings['popup_banner_frequency'] ?? 'once_session'),
                'pages' => ($settings['popup_banner_pages'] ?? 'all_except_offers') === 'all' ? 'all_except_offers' : (string) ($settings['popup_banner_pages'] ?? 'all_except_offers'),
                'close_only_cross' => ($settings['popup_banner_close_only_cross'] ?? '1') === '1',
                'version' => $ver,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // 2. Dedicated Popup specifically for the New Offers Page (/offers) with its own AI image
            DB::table('popup_banners')->insert([
                'name' => 'Offers Page VIP Welcome Popup',
                'is_active' => true,
                'sort_order' => 2,
                'image' => null,
                'use_ai_image' => true,
                'ai_image_path' => 'images/offers-page-popup-ai.webp',
                'coupon_id' => $existingCouponId,
                'badge' => null,
                'title' => null,
                'text' => null,
                'show_button' => true,
                'button_text' => null,
                'button_url' => '#special-offers',
                'show_secondary_button' => true,
                'secondary_button_text' => null,
                'secondary_button_url' => '#promo-codes',
                'delay_seconds' => 2,
                'frequency' => 'once_session',
                'pages' => 'offers_only',
                'close_only_cross' => true,
                'version' => $ver,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            Cache::forget('active_popup_banners_v1');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('popup_banners');
    }
};
