<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

use App\Services\GeminiService;

class SettingController extends Controller
{
    public function index()
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();

        $metaDiagnostics = null;
        if (request('tab') === 'tracking') {
            $recentOrders = \App\Models\Order::latest('id')->take(30)->get();
            $totalOrders = $recentOrders->count();
            $pct = fn(int $count) => $totalOrders > 0 ? round(($count / $totalOrders) * 100) : 0;

            $cityCovered = $recentOrders->filter(fn($o) => !empty($o->city) || !empty(\App\Jobs\SendFacebookCapiEvent::extractCityFromAddress($o->address)))->count();
            $metaDiagnostics = [
                'sample_size' => $totalOrders,
                'coverage' => [
                    'fbp' => $pct($recentOrders->whereNotNull('fbp')->filter(fn($o) => $o->fbp !== '')->count()),
                    'fbc' => $pct($recentOrders->whereNotNull('fbc')->filter(fn($o) => $o->fbc !== '')->count()),
                    'external_id' => $pct($recentOrders->filter(fn($o) => !empty($o->external_id) || !empty($o->user_id))->count()),
                    'phone' => $pct($recentOrders->filter(fn($o) => !empty($o->phone))->count()),
                    'name' => $pct($recentOrders->filter(fn($o) => !empty($o->name))->count()),
                    'city' => $pct($cityCovered),
                    'ip' => $pct($recentOrders->filter(fn($o) => !empty($o->ip_address))->count()),
                    'user_agent' => $pct($recentOrders->filter(fn($o) => !empty($o->user_agent))->count()),
                    'purchase_sent' => $pct($recentOrders->whereNotNull('capi_purchase_sent_at')->count()),
                ],
                'purchase_sent_count' => $recentOrders->whereNotNull('capi_purchase_sent_at')->count(),
                'purchase_unsent_count' => $recentOrders->whereNull('capi_purchase_sent_at')->where('status', '!=', 'cancelled')->count(),
                'recent_events' => \Illuminate\Support\Facades\Cache::get('meta_capi_recent_events', []),
            ];
        }

        $popupCoupons = collect();
        $popupBanners = collect();
        $editingPopup = null;
        if (request('tab') === 'popup') {
            if (\Illuminate\Support\Facades\Schema::hasTable('coupons')) {
                $popupCoupons = \App\Models\Coupon::orderByDesc('is_active')->latest()->get();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('popup_banners')) {
                $popupBanners = \App\Models\PopupBanner::with('coupon')->ordered()->get();
                if (request()->filled('edit_popup')) {
                    $editingPopup = \App\Models\PopupBanner::with('coupon')->find((int) request('edit_popup'));
                }
            }
        }

        $mlHealth = null;
        if (request('tab') === 'ai') {
            $mlHealth = app(\App\Services\BehavioralRecommendationService::class)->getAdminHealthStatus();
        }

        return view('admin.settings.index', compact('settings', 'metaDiagnostics', 'popupCoupons', 'popupBanners', 'editingPopup', 'mlHealth'));
    }

    public function store(Request $request)
    {
        $currentTab = $request->input('current_tab', 'general');
        $data = $request->except(['_token', 'current_tab', 'remove_popup_banner_image']);

        // Handle explicit removal of popup banner image
        if ($request->boolean('remove_popup_banner_image')) {
            $existingPopupImg = Setting::where('key', 'popup_banner_image')->value('value');
            if ($existingPopupImg && Storage::disk('public')->exists($existingPopupImg)) {
                Storage::disk('public')->delete($existingPopupImg);
            }
            $data['popup_banner_image'] = '';
        }

        // Handle all file uploads dynamically (auto-optimize hero sliders & banners to WebP)
        $optimizer = app(\App\Services\ImageOptimizationService::class);
        foreach ($request->allFiles() as $key => $file) {
            $isSliderOrBanner = str_contains($key, 'slider') || str_contains($key, 'preview') || str_contains($key, 'default_perfume') || str_contains($key, 'popup_banner');
            $maxWidth = str_contains($key, 'popup_banner') ? 1200 : 1600;
            $path = $isSliderOrBanner
                ? $optimizer->storeOptimized($file, 'settings', $maxWidth, 82)
                : $file->store('settings', 'public');
            $data[$key] = $path;
        }

        if ($currentTab === 'popup') {
            $data['popup_banner_version'] = (string) time();
        }

        // Sanitize website font selections against FontHelper whitelists
        if (isset($data['font_english']) && !array_key_exists($data['font_english'], \App\Support\FontHelper::englishFonts())) {
            $data['font_english'] = \App\Support\FontHelper::DEFAULT_ENGLISH;
        }
        if (isset($data['font_bangla']) && !array_key_exists($data['font_bangla'], \App\Support\FontHelper::banglaFonts())) {
            $data['font_bangla'] = \App\Support\FontHelper::DEFAULT_BANGLA;
        }
        if (isset($data['font_heading']) && !array_key_exists($data['font_heading'], \App\Support\FontHelper::headingFonts())) {
            $data['font_heading'] = \App\Support\FontHelper::DEFAULT_HEADING;
        }

        // Normalize & sanitize social media profile URLs
        foreach (array_keys(\App\Support\SocialHelper::platforms()) as $socialKey) {
            if (array_key_exists($socialKey, $data)) {
                $data[$socialKey] = \App\Support\SocialHelper::sanitizeUrl(is_string($data[$socialKey]) ? $data[$socialKey] : null);
            }
        }

        foreach ($data as $key => $value) {
            if ($value instanceof \Illuminate\Http\UploadedFile) {
                continue;
            }
            
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        \Illuminate\Support\Facades\Cache::forget('site_settings');
        \Illuminate\Support\Facades\Cache::forget('home_page_data_v1');
        \Illuminate\Support\Facades\Cache::forget('active_popup_banners_v1');

        return redirect()->route('admin.settings.index', ['tab' => $currentTab])->with('success', 'Settings updated successfully.');
    }

    public function testGemini(Request $request, GeminiService $gemini)
    {
        $apiKey = $request->input('gemini_api_key');
        $model = $request->input('gemini_model');

        $result = $gemini->testConnection($apiKey, $model);

        return response()->json($result);
    }

    public function syncMlEmbeddings(Request $request, \App\Services\BehavioralRecommendationService $mlService)
    {
        $batchSize = max(1, min(25, (int) $request->input('batch_size', 12)));
        $force = $request->boolean('force');

        $result = $mlService->syncEmbeddingsBatch($batchSize, $force);
        $result['health'] = $mlService->getAdminHealthStatus();

        return response()->json($result);
    }

    public function rebuildMlCoOccurrence(\App\Services\BehavioralRecommendationService $mlService)
    {
        $matrix = $mlService->rebuildCoOccurrenceMatrix();

        return response()->json([
            'success' => true,
            'indexed_products' => count($matrix),
            'message' => 'Rebuilt order & custom combo co-occurrence pairings (' . count($matrix) . ' products linked).',
            'health' => $mlService->getAdminHealthStatus(),
        ]);
    }

    public function clearMlWarning(Request $request, \App\Services\BehavioralRecommendationService $mlService)
    {
        $mlService->clearApiError();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'health' => $mlService->getAdminHealthStatus()]);
        }

        return back()->with('success', 'AI embedding warning dismissed.');
    }

    public function testCapi(Request $request)
    {
        $pixelId = trim($request->input('fb_pixel_id') ?: (Setting::where('key', 'fb_pixel_id')->value('value') ?? ''));
        $accessToken = trim($request->input('capi_token') ?: (Setting::where('key', 'capi_token')->value('value') ?? ''));
        $testEventCode = trim($request->input('capi_test_code') ?: (Setting::where('key', 'capi_test_code')->value('value') ?? ''));

        if (empty($pixelId) || empty($accessToken)) {
            return response()->json([
                'success' => false,
                'message' => 'Both Facebook Pixel ID and Conversions API (CAPI) Token are required to test.'
            ]);
        }

        $eventData = [
            'event_name' => 'TestEvent',
            'event_time' => time(),
            'action_source' => 'website',
            'event_source_url' => config('app.url'),
            'user_data' => [
                'client_ip_address' => \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip(),
                'client_user_agent' => $request->userAgent(),
                'country' => [hash('sha256', 'bd')],
                'em' => [hash('sha256', 'admin-test@example.com')],
                'external_id' => [hash('sha256', 'admin_test_' . (auth()->id() ?? '0'))],
            ],
            'custom_data' => [
                'status' => 'ok',
                'description' => 'Admin panel CAPI diagnostic ping',
            ]
        ];

        $payload = [
            'data' => [$eventData],
            'access_token' => $accessToken,
        ];

        if (!empty($testEventCode)) {
            $payload['test_event_code'] = $testEventCode;
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(6)
                ->post("https://graph.facebook.com/v21.0/{$pixelId}/events", $payload);

            $data = $response->json();

            if ($response->successful()) {
                $received = $data['events_received'] ?? 1;
                return response()->json([
                    'success' => true,
                    'message' => "Success! Meta Graph API accepted the event ({$received} event received).",
                    'events_received' => $received,
                    'fbtrace_id' => $data['fbtrace_id'] ?? null,
                    'details' => $data,
                ]);
            } else {
                $errorMessage = $data['error']['message'] ?? 'Meta API error';
                return response()->json([
                    'success' => false,
                    'message' => 'Meta API Error: ' . $errorMessage,
                    'details' => $data,
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Network/Connection error: ' . $e->getMessage()
            ]);
        }
    }

    public function testSmtp(Request $request, \App\Services\MailConfigService $mailService)
    {
        $testEmail = trim($request->input('test_email'));
        if (empty($testEmail) || !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide a valid recipient email address to test.'
            ]);
        }

        $override = [
            'mail_mailer' => $request->input('mail_mailer', 'smtp'),
            'mail_host' => $request->input('mail_host'),
            'mail_port' => $request->input('mail_port'),
            'mail_username' => $request->input('mail_username'),
            'mail_password' => $request->input('mail_password'),
            'mail_encryption' => $request->input('mail_encryption'),
            'mail_from_address' => $request->input('mail_from_address'),
            'mail_from_name' => $request->input('mail_from_name'),
        ];

        $result = $mailService->testConnection($testEmail, $override);

        return response()->json($result);
    }

    public function testSteadfast(Request $request, \App\Services\SteadfastService $steadfast)
    {
        $override = [
            'steadfast_base_url' => $request->input('steadfast_base_url'),
            'steadfast_api_key' => $request->input('steadfast_api_key'),
            'steadfast_secret_key' => $request->input('steadfast_secret_key'),
        ];

        $ping = $steadfast->ping($override);
        if (!$ping['success']) {
            return response()->json([
                'success' => false,
                'message' => 'Could not reach Steadfast API (/ping failed): ' . ($ping['message'] ?? ('HTTP ' . $ping['status'])),
                'ping' => $ping,
            ]);
        }

        $balance = $steadfast->getBalance($override);
        return response()->json(array_merge($balance, ['ping' => $ping]));
    }

    public function testPathao(Request $request, \App\Services\PathaoService $pathao)
    {
        $override = [
            'pathao_environment' => $request->input('pathao_environment'),
            'pathao_base_url' => $request->input('pathao_base_url'),
            'pathao_client_id' => $request->input('pathao_client_id'),
            'pathao_client_secret' => $request->input('pathao_client_secret'),
            'pathao_username' => $request->input('pathao_username'),
            'pathao_password' => $request->input('pathao_password'),
        ];

        return response()->json($pathao->getStores($override));
    }

    public function testRedx(Request $request, \App\Services\RedxService $redx)
    {
        $override = [
            'redx_environment' => $request->input('redx_environment'),
            'redx_base_url' => $request->input('redx_base_url'),
            'redx_api_token' => $request->input('redx_api_token'),
        ];

        return response()->json($redx->testConnection($override));
    }

    public function clearAllCaches(Request $request)
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            $optimizeOutput = \Illuminate\Support\Facades\Artisan::output();
            \Illuminate\Support\Facades\Artisan::call('view:clear');
            \Illuminate\Support\Facades\Artisan::call('cache:clear');
            \Illuminate\Support\Facades\Artisan::call('config:clear');
            \Illuminate\Support\Facades\Artisan::call('route:clear');
            foreach (['site_settings', 'nav_categories', 'quick_featured_products', 'home_page_data_v1', 'sitemap_xml_v1'] as $k) {
                \Illuminate\Support\Facades\Cache::forget($k);
            }

            if ($request->isMethod('post')) {
                return back()->with('success', 'All application, view, config, route, and store caches cleared!');
            }

            return response(
                'All caches cleared successfully! (config, cache, views, routes, site_settings, home_page)<br><pre>' . e($optimizeOutput) . '</pre>',
                200,
                ['Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0']
            );
        } catch (\Throwable $e) {
            if ($request->isMethod('post')) {
                return back()->with('error', 'Failed to clear caches: ' . $e->getMessage());
            }
            return response('Error: ' . e($e->getMessage()), 500);
        }
    }

    public function runMigrations(Request $request)
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            $output = trim(\Illuminate\Support\Facades\Artisan::output());
            if ($request->isMethod('post')) {
                return back()->with('success', 'Migrations executed: ' . ($output ?: 'Nothing to migrate.'));
            }
            return response('Migrations ran successfully! <br><pre>' . e($output) . '</pre>', 200);
        } catch (\Throwable $e) {
            if ($request->isMethod('post')) {
                return back()->with('error', 'Migration failed: ' . $e->getMessage());
            }
            return response('Error: ' . e($e->getMessage()), 500);
        }
    }

    public function optimizeImages(Request $request, \App\Services\ImageOptimizationService $optimizer)
    {
        $prune = $request->boolean('prune_orphans', true);
        $res = $optimizer->optimizeExistingUploads($prune, 100 * 1024);

        return back()->with(
            'success',
            "Image optimization complete: {$res['converted']} image(s) converted to WebP (saved {$res['saved_kb']} KB), {$res['pruned_orphans']} orphan file(s) cleaned."
        );
    }

    public function downloadDatabaseBackup()
    {
        $tables = [
            'settings', 'categories', 'products', 'product_reviews', 'review_screenshots',
            'combo_bottle_variations', 'combo_packs', 'combo_perfumes', 'combo_perfume_stickers',
            'coupons', 'orders', 'order_items', 'abandoned_checkouts', 'newsletter_subscribers', 'contact_messages',
        ];

        $snapshot = [
            'app' => config('app.name', 'Nawarika'),
            'exported_at' => now('Asia/Dhaka')->toIso8601String(),
            'tables' => [],
        ];

        foreach ($tables as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
                $snapshot['tables'][$table] = \Illuminate\Support\Facades\DB::table($table)->get()->toArray();
            }
        }

        $filename = 'nawarika-backup-' . now('Asia/Dhaka')->format('Y-m-d_His') . '.json';

        return response(
            json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            200,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'no-store, no-cache',
            ]
        );
    }
}
