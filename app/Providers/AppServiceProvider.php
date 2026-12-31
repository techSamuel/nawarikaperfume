<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        date_default_timezone_set(config('app.timezone', 'Asia/Dhaka'));
        Paginator::useBootstrapFive();

        View::composer('*', function ($view) {
            try {
                $settings = Cache::remember('site_settings', 60 * 24, function () {
                    return Setting::pluck('value', 'key')->toArray();
                });
            } catch (\Throwable $e) {
                $settings = [];
            }

            $view->with('settings', $settings);
            $view->with('themeConfig', \App\Support\ThemeHelper::fromSettings($settings));
            $view->with('fontConfig', \App\Support\FontHelper::fromSettings($settings));
        });

        View::composer('layouts.app', function ($view) {
            try {
                $navCategories = Cache::remember('nav_categories', 600, function () {
                    return Category::active()
                        ->orderBy('name')
                        ->get(['id', 'name', 'name_bn', 'slug']);
                });
                $quickFeaturedProducts = Cache::remember('quick_featured_products', 600, function () {
                    return Product::active()
                        ->featured()
                        ->orderBy('featured_order')
                        ->orderBy('id')
                        ->take(4)
                        ->get(['id', 'name', 'name_bn', 'slug']);
                });
            } catch (\Throwable $e) {
                $navCategories = collect();
                $quickFeaturedProducts = collect();
            }

            $popupBannerCoupon = null;
            try {
                $viewSettings = $view->getData()['settings'] ?? Cache::remember('site_settings', 60 * 24, function () {
                    return Setting::pluck('value', 'key')->toArray();
                });
                if (
                    ($viewSettings['popup_banner_enabled'] ?? '0') === '1'
                    && !empty($viewSettings['popup_banner_coupon_id'])
                    && \Illuminate\Support\Facades\Schema::hasTable('coupons')
                ) {
                    $couponId = (int) $viewSettings['popup_banner_coupon_id'];
                    $popupBannerCoupon = Cache::remember('popup_banner_coupon_' . $couponId, 300, function () use ($couponId) {
                        return \App\Models\Coupon::find($couponId);
                    });
                }
            } catch (\Throwable $e) {
                $popupBannerCoupon = null;
            }

            $activePopupBanners = collect();
            $hasPopupBannersTable = false;
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('popup_banners')) {
                    $hasPopupBannersTable = true;
                    $activePopupBanners = Cache::remember('active_popup_banners_v1', 300, function () {
                        return \App\Models\PopupBanner::with('coupon')->active()->ordered()->get();
                    });
                }
            } catch (\Throwable $e) {
                $activePopupBanners = collect();
            }

            $view->with('navCategories', $navCategories)
                 ->with('quickFeaturedProducts', $quickFeaturedProducts)
                 ->with('popupBannerCoupon', $popupBannerCoupon)
                 ->with('activePopupBanners', $activePopupBanners)
                 ->with('hasPopupBannersTable', $hasPopupBannersTable);
        });
    }
}
