<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\CustomComboController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductReviewController;
use App\Http\Controllers\Admin\ScreenshotReviewController;
use App\Http\Controllers\Admin\VisitorLogController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// Public Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/shop', [ShopController::class, 'index'])->name('shop');
Route::get('/offers', [\App\Http\Controllers\OfferController::class, 'index'])->name('offers.index');
Route::get('/offers/{slug}', [\App\Http\Controllers\OfferController::class, 'show'])->name('offers.show');
Route::get('/custom-combo', [HomeController::class, 'customCombo'])->name('custom-combo.index');
Route::get('/product/{slug}', [ShopController::class, 'show'])->name('product.show');
Route::post('/product/{slug}/reviews', [ShopController::class, 'submitReview'])->middleware('throttle:6,1')->name('product.reviews.submit');
Route::get('/track', [HomeController::class, 'trackPage'])->name('order.track.page');
Route::get('/track-order', [HomeController::class, 'trackOrder'])->name('order.track');
Route::get('/language/{locale}', [HomeController::class, 'switchLanguage'])->name('language.switch');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact');
Route::post('/contact', [HomeController::class, 'submitContact'])->name('contact.submit');
Route::post('/subscribe', [HomeController::class, 'subscribe'])->name('subscribe');

// Wishlist Routes
Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
Route::post('/wishlist/toggle/{product}', [WishlistController::class, 'toggle'])->name('wishlist.toggle');
Route::delete('/wishlist/remove/{product}', [WishlistController::class, 'remove'])->name('wishlist.remove');
Route::get('/wishlist/count', [WishlistController::class, 'count'])->name('wishlist.count');

Route::get('/faq', [HomeController::class, 'faq'])->name('faq');
Route::get('/shipping-policy', [HomeController::class, 'shippingPolicy'])->name('shipping.policy');
Route::get('/return-policy', [HomeController::class, 'returnPolicy'])->name('return.policy');
Route::get('/privacy-policy', [HomeController::class, 'privacyPolicy'])->name('privacy.policy');
Route::get('/api/products/search', [ShopController::class, 'liveSearch'])->name('api.products.search');
Route::post('/api/visitor/ping', [ShopController::class, 'pingVisitorLog'])->name('api.visitor.ping');
Route::post('/api/meta/match', [CheckoutController::class, 'captureMetaMatch'])->name('api.meta.match');
Route::post('/api/meta/chat-order', [CheckoutController::class, 'trackChatOrder'])->name('api.meta.chat-order');
Route::get('/facebook-catalog.xml', [ShopController::class, 'facebookCatalogFeed'])->name('facebook.catalog.feed');
Route::get('/google-merchant-feed.xml', [ShopController::class, 'googleMerchantFeed'])->name('google.merchant.feed');
Route::get('/google-product-reviews.xml', [ShopController::class, 'googleProductReviewsFeed'])->name('google.product.reviews.feed');
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('sitemap');

// Live Courier Webhooks (CSRF-exempt)
Route::post('/webhooks/steadfast', [\App\Http\Controllers\CourierWebhookController::class, 'steadfast'])->name('webhooks.steadfast');
Route::post('/webhooks/pathao', [\App\Http\Controllers\CourierWebhookController::class, 'pathao'])->name('webhooks.pathao');
Route::post('/webhooks/redx', [\App\Http\Controllers\CourierWebhookController::class, 'redx'])->name('webhooks.redx');

// Maintenance Utility Routes (Admin Authenticated Only)
Route::middleware(['auth', \App\Http\Middleware\AdminMiddleware::class])->group(function () {
    Route::get('/run-migrations', [\App\Http\Controllers\Admin\SettingController::class, 'runMigrations'])->name('maintenance.migrations');
    Route::get('/clear-cache', [\App\Http\Controllers\Admin\SettingController::class, 'clearAllCaches'])->name('maintenance.clear-cache');
});

// Cart Routes
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add/{id}', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/add-combo', [CartController::class, 'addCombo'])->name('cart.add-combo');
Route::post('/cart/add-offer', [CartController::class, 'addOffer'])->name('cart.add-offer');
Route::patch('/cart/update/{id}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/remove/{id}', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
Route::get('/cart/count', [CartController::class, 'count'])->name('cart.count');
Route::post('/cart/coupon/apply', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('/cart/coupon/remove', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::get('/checkout/sidebar', [CheckoutController::class, 'sidebar'])->name('checkout.sidebar');

// Checkout Routes (Public)
Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/order/confirmation/{orderNumber}', [CheckoutController::class, 'confirmation'])->name('order.confirmation');
Route::post('/order/{orderNumber}/add-upsell', [CheckoutController::class, 'addPostOrderUpsell'])->name('order.add-upsell');

// Authenticated Routes
Route::middleware('auth')->group(function () {


    // Account Routes
    Route::get('/account/orders', [AccountController::class, 'orders'])->name('account.orders');
    Route::get('/account/orders/{orderNumber}', [AccountController::class, 'orderDetail'])->name('account.order-detail');

    // Profile Routes (Breeze)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Admin Routes
Route::middleware(['auth', \App\Http\Middleware\AdminMiddleware::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::get('/products/organizer', [ProductController::class, 'organizer'])->name('products.organizer');
        Route::post('/products/organizer/update-order', [ProductController::class, 'updateOrder'])->name('products.organizer.update-order');
        Route::post('/products/{product}/toggle-featured', [ProductController::class, 'toggleFeatured'])->name('products.toggle-featured');
        Route::resource('products', ProductController::class)->except(['show']);
        Route::post('/products/{product}/generate-ai-reviews', [ProductReviewController::class, 'generateAiReviews'])->name('products.generate-ai-reviews');
        Route::post('/products/{product}/save-ai-reviews', [ProductReviewController::class, 'saveAiReviews'])->name('products.save-ai-reviews');
        Route::post('/product-reviews', [ProductReviewController::class, 'store'])->name('product-reviews.store');
        Route::patch('/product-reviews/{review}/toggle', [ProductReviewController::class, 'toggleApproval'])->name('product-reviews.toggle');
        Route::delete('/product-reviews/{review}', [ProductReviewController::class, 'destroy'])->name('product-reviews.destroy');

        Route::get('/screenshot-reviews', [ScreenshotReviewController::class, 'index'])->name('screenshot-reviews.index');
        Route::post('/screenshot-reviews', [ScreenshotReviewController::class, 'store'])->name('screenshot-reviews.store');
        Route::post('/screenshot-reviews/bulk-action', [ScreenshotReviewController::class, 'bulkAction'])->name('screenshot-reviews.bulk-action');
        Route::post('/screenshot-reviews/toggle-random', [ScreenshotReviewController::class, 'toggleRandomOrder'])->name('screenshot-reviews.toggle-random');
        Route::put('/screenshot-reviews/{screenshotReview}', [ScreenshotReviewController::class, 'update'])->name('screenshot-reviews.update');
        Route::post('/screenshot-reviews/{screenshotReview}/toggle-active', [ScreenshotReviewController::class, 'toggleActive'])->name('screenshot-reviews.toggle-active');
        Route::delete('/screenshot-reviews/{screenshotReview}', [ScreenshotReviewController::class, 'destroy'])->name('screenshot-reviews.destroy');

        Route::get('/custom-combos', [CustomComboController::class, 'index'])->name('custom-combos.index');
        Route::post('/custom-combos/settings', [CustomComboController::class, 'updateSettings'])->name('custom-combos.settings');
        Route::post('/custom-combos/sync-single-products', [CustomComboController::class, 'syncSingleProducts'])->name('custom-combos.sync-single-products');
        Route::get('/custom-combos/download-images', [CustomComboController::class, 'downloadImages'])->name('custom-combos.download-images');
        Route::post('/custom-combos/packs', [CustomComboController::class, 'storePack'])->name('custom-combos.packs.store');
        Route::put('/custom-combos/packs/{comboPack}', [CustomComboController::class, 'updatePack'])->name('custom-combos.packs.update');
        Route::delete('/custom-combos/packs/{comboPack}', [CustomComboController::class, 'destroyPack'])->name('custom-combos.packs.destroy');
        Route::post('/custom-combos/perfumes', [CustomComboController::class, 'storePerfume'])->name('custom-combos.perfumes.store');
        Route::post('/custom-combos/perfumes/{comboPerfume}/sync-products', [CustomComboController::class, 'syncSinglePerfume'])->name('custom-combos.perfumes.sync-products');
        Route::get('/custom-combos/perfumes/{comboPerfume}/download-images', [CustomComboController::class, 'downloadImages'])->name('custom-combos.perfumes.download-images');
        Route::put('/custom-combos/perfumes/{comboPerfume}', [CustomComboController::class, 'updatePerfume'])->name('custom-combos.perfumes.update');
        Route::delete('/custom-combos/perfumes/{comboPerfume}', [CustomComboController::class, 'destroyPerfume'])->name('custom-combos.perfumes.destroy');
        Route::post('/custom-combos/variations', [CustomComboController::class, 'storeVariation'])->name('custom-combos.variations.store');
        Route::put('/custom-combos/variations/{variation}', [CustomComboController::class, 'updateVariation'])->name('custom-combos.variations.update');
        Route::delete('/custom-combos/variations/{variation}', [CustomComboController::class, 'destroyVariation'])->name('custom-combos.variations.destroy');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::post('/orders/bulk-status', [OrderController::class, 'bulkStatus'])->name('orders.bulk-status');
        Route::post('/orders/bulk-delete', [OrderController::class, 'bulkDelete'])->name('orders.bulk-delete');
        Route::post('/orders/bulk-courier', [OrderController::class, 'bulkCourier'])->name('orders.bulk-courier');
        Route::post('/orders/sync-all-courier', [OrderController::class, 'syncAllCourierStatuses'])->name('orders.sync-all-courier');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');
        Route::post('/orders/{order}/items', [OrderController::class, 'addItem'])->name('orders.items.store');
        Route::put('/orders/{order}/items/{item}', [OrderController::class, 'updateItem'])->name('orders.items.update');
        Route::delete('/orders/{order}/items/{item}', [OrderController::class, 'deleteItem'])->name('orders.items.destroy');
        Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::post('/orders/{order}/send-courier', [OrderController::class, 'sendCourier'])->name('orders.send-courier');
        Route::post('/orders/{order}/sync-courier-status', [OrderController::class, 'syncCourierStatus'])->name('orders.sync-courier-status');
        Route::post('/orders/{order}/send-capi-purchase', [OrderController::class, 'sendCapiPurchase'])->name('orders.send-capi-purchase');
        Route::post('/orders/{order}/fraud-check', [OrderController::class, 'checkFraud'])->name('orders.fraud-check');
        Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');

        Route::resource('users', \App\Http\Controllers\Admin\UserController::class)->except(['create', 'store']);
        Route::post('/users/{user}/toggle-ban', [\App\Http\Controllers\Admin\UserController::class, 'toggleBan'])->name('users.toggle-ban');

        Route::get('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'store'])->name('settings.store');
        Route::post('/popup-banners', [\App\Http\Controllers\Admin\PopupBannerController::class, 'store'])->name('popup-banners.store');
        Route::put('/popup-banners/{popupBanner}', [\App\Http\Controllers\Admin\PopupBannerController::class, 'update'])->name('popup-banners.update');
        Route::patch('/popup-banners/{popupBanner}/toggle', [\App\Http\Controllers\Admin\PopupBannerController::class, 'toggle'])->name('popup-banners.toggle');
        Route::delete('/popup-banners/{popupBanner}', [\App\Http\Controllers\Admin\PopupBannerController::class, 'destroy'])->name('popup-banners.destroy');
        Route::post('/settings/clear-cache', [\App\Http\Controllers\Admin\SettingController::class, 'clearAllCaches'])->name('settings.clear-cache');
        Route::post('/settings/run-migrations', [\App\Http\Controllers\Admin\SettingController::class, 'runMigrations'])->name('settings.run-migrations');
        Route::post('/settings/optimize-images', [\App\Http\Controllers\Admin\SettingController::class, 'optimizeImages'])->name('settings.optimize-images');
        Route::get('/settings/backup-database', [\App\Http\Controllers\Admin\SettingController::class, 'downloadDatabaseBackup'])->name('settings.backup-db');

        Route::get('/offers', [\App\Http\Controllers\Admin\OfferController::class, 'index'])->name('offers.index');
        Route::get('/offers/create', [\App\Http\Controllers\Admin\OfferController::class, 'create'])->name('offers.create');
        Route::post('/offers', [\App\Http\Controllers\Admin\OfferController::class, 'store'])->name('offers.store');
        Route::get('/offers/{offer}/edit', [\App\Http\Controllers\Admin\OfferController::class, 'edit'])->name('offers.edit');
        Route::put('/offers/{offer}', [\App\Http\Controllers\Admin\OfferController::class, 'update'])->name('offers.update');
        Route::patch('/offers/{offer}/toggle', [\App\Http\Controllers\Admin\OfferController::class, 'toggle'])->name('offers.toggle');
        Route::patch('/offers/{offer}/toggle-shop', [\App\Http\Controllers\Admin\OfferController::class, 'toggleShop'])->name('offers.toggle-shop');
        Route::delete('/offers/{offer}', [\App\Http\Controllers\Admin\OfferController::class, 'destroy'])->name('offers.destroy');

        Route::get('/coupons', [\App\Http\Controllers\Admin\CouponController::class, 'index'])->name('coupons.index');
        Route::post('/coupons', [\App\Http\Controllers\Admin\CouponController::class, 'store'])->name('coupons.store');
        Route::put('/coupons/{coupon}', [\App\Http\Controllers\Admin\CouponController::class, 'update'])->name('coupons.update');
        Route::patch('/coupons/{coupon}/toggle', [\App\Http\Controllers\Admin\CouponController::class, 'toggle'])->name('coupons.toggle');
        Route::delete('/coupons/{coupon}', [\App\Http\Controllers\Admin\CouponController::class, 'destroy'])->name('coupons.destroy');
        Route::post('/settings/test-gemini', [\App\Http\Controllers\Admin\SettingController::class, 'testGemini'])->name('settings.test-gemini');
        Route::post('/settings/ml/sync-embeddings', [\App\Http\Controllers\Admin\SettingController::class, 'syncMlEmbeddings'])->name('settings.ml.sync-embeddings');
        Route::post('/settings/ml/rebuild-cooccurrence', [\App\Http\Controllers\Admin\SettingController::class, 'rebuildMlCoOccurrence'])->name('settings.ml.rebuild-cooccurrence');
        Route::post('/settings/ml/clear-warning', [\App\Http\Controllers\Admin\SettingController::class, 'clearMlWarning'])->name('settings.ml.clear-warning');
        Route::post('/settings/test-capi', [\App\Http\Controllers\Admin\SettingController::class, 'testCapi'])->name('settings.test-capi');
        Route::post('/settings/test-smtp', [\App\Http\Controllers\Admin\SettingController::class, 'testSmtp'])->name('settings.test-smtp');
        Route::post('/settings/test-steadfast', [\App\Http\Controllers\Admin\SettingController::class, 'testSteadfast'])->name('settings.test-steadfast');
        Route::post('/settings/test-pathao', [\App\Http\Controllers\Admin\SettingController::class, 'testPathao'])->name('settings.test-pathao');
        Route::post('/settings/test-redx', [\App\Http\Controllers\Admin\SettingController::class, 'testRedx'])->name('settings.test-redx');

        Route::get('/contact-messages', [\App\Http\Controllers\Admin\ContactMessageController::class, 'index'])->name('contact-messages.index');
        Route::get('/contact-messages/{contact_message}', [\App\Http\Controllers\Admin\ContactMessageController::class, 'show'])->name('contact-messages.show');
        Route::delete('/contact-messages/{contact_message}', [\App\Http\Controllers\Admin\ContactMessageController::class, 'destroy'])->name('contact-messages.destroy');

        Route::get('/visitors', [VisitorLogController::class, 'index'])->name('visitors.index');
        Route::patch('/visitors/abandoned/{abandonedCheckout}/status', [VisitorLogController::class, 'updateAbandonedStatus'])->name('visitors.abandoned.status');
        Route::delete('/visitors/abandoned/{abandonedCheckout}', [VisitorLogController::class, 'destroyAbandoned'])->name('visitors.abandoned.destroy');
        Route::delete('/visitors/{visitorLog}', [VisitorLogController::class, 'destroy'])->name('visitors.destroy');
        Route::post('/visitors/clear', [VisitorLogController::class, 'clearAll'])->name('visitors.clear');
    });

require __DIR__.'/auth.php';
