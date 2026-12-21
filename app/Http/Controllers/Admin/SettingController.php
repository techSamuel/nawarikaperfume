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

        return view('admin.settings.index', compact('settings', 'metaDiagnostics'));
    }

    public function store(Request $request)
    {
        $currentTab = $request->input('current_tab', 'general');
        $data = $request->except(['_token', 'current_tab']);

        // Handle all file uploads dynamically
        foreach ($request->allFiles() as $key => $file) {
            $path = $file->store('settings', 'public');
            $data[$key] = $path;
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

        return redirect()->route('admin.settings.index', ['tab' => $currentTab])->with('success', 'Settings updated successfully.');
    }

    public function testGemini(Request $request, GeminiService $gemini)
    {
        $apiKey = $request->input('gemini_api_key');
        $model = $request->input('gemini_model');

        $result = $gemini->testConnection($apiKey, $model);

        return response()->json($result);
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
}
