<?php

namespace App\Http\Middleware;

use App\Jobs\SendFacebookCapiEvent;
use App\Models\Product;
use App\Models\VisitorLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class TrackVisitorLog
{
    use \App\Traits\VisitorDetectionTrait;

    public function handle(Request $request, Closure $next): Response
    {
        // Keep session in sync with unencrypted Meta tracking cookies managed by EnsureMetaTrackingCookies
        if ($request->hasSession()) {
            $fbc = $request->attributes->get('meta_fbc') ?? $request->cookie('_fbc');
            if ($fbc && !$request->session()->has('fbc')) {
                $request->session()->put('fbc', $fbc);
            }
            $fbp = $request->attributes->get('meta_fbp') ?? $request->cookie('_fbp');
            if ($fbp && !$request->session()->has('fbp')) {
                $request->session()->put('fbp', $fbp);
            }
        }

        $response = $next($request);

        // Skip logging for AJAX, API, admin, feeds, sitemaps, and utility endpoints
        if (
            $request->ajax()
            || $request->expectsJson()
            || !$request->isMethod('GET')
            || $request->is('admin', 'admin/*', 'api/*', 'webhooks/*', 'cart/*', 'checkout/sidebar', 'sitemap.xml', 'robots.txt', 'facebook-catalog.xml', 'google-merchant-feed.xml', 'google-product-reviews.xml', 'clear-cache', 'run-*')
        ) {
            return $response;
        }

        $userAgent = (string) $request->header('User-Agent', '');
        if ($userAgent !== '' && preg_match('/bot|crawl|spider|slurp|facebookexternalhit|meta-externalagent|whatsapp|bingpreview|lighthouse|pagespeed|gtmetrix|headlesschrome|python-requests|curl/i', $userAgent)) {
            return $response;
        }

        try {
            $ip = SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip();
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;

            // Session+path throttling: avoid logging identical path reload within 30 seconds
            $throttleKey = 'visitor_log_' . md5(($sessionId ?: $ip) . '_' . $request->path());
            if (cache()->has($throttleKey)) {
                return $response;
            }
            cache()->put($throttleKey, true, now()->addSeconds(30));

            $referer = (string) $request->header('referer', '');
            [$trafficSource, $utmSource, $utmCampaign] = $this->resolveAttribution($request, $referer);

            // Persist first-touch attribution in session for multi-page journeys
            if ($request->hasSession()) {
                if ($trafficSource !== 'Direct' || !$request->session()->has('visitor_traffic_source')) {
                    if (!$request->session()->has('visitor_traffic_source') || $request->session()->get('visitor_traffic_source') === 'Direct') {
                        $request->session()->put('visitor_traffic_source', $trafficSource);
                    }
                }
                if ($utmSource && !$request->session()->has('visitor_utm_source')) {
                    $request->session()->put('visitor_utm_source', $utmSource);
                }
                if ($utmCampaign && !$request->session()->has('visitor_utm_campaign')) {
                    $request->session()->put('visitor_utm_campaign', $utmCampaign);
                }
                $trafficSource = $request->session()->get('visitor_traffic_source', $trafficSource);
                $utmSource = $request->session()->get('visitor_utm_source', $utmSource);
                $utmCampaign = $request->session()->get('visitor_utm_campaign', $utmCampaign);
            }

            [$pageType, $productId, $funnelStage] = $this->classifyPage($request);

            $user = Auth::user();
            $payload = [
                'ip_address' => $ip,
                'user_id' => $user ? $user->id : null,
                'user_type' => $user ? ($user->isAdmin() ? 'Admin' : 'Logged-in User') : 'Guest',
                'user_name' => $user ? $user->name : null,
                'user_email' => $user ? $user->email : null,
                'user_agent' => substr($userAgent, 0, 500),
                'device_type' => $this->detectDevice($userAgent),
                'browser' => $this->detectBrowser($userAgent),
                'platform' => $this->detectPlatform($userAgent),
                'timezone' => $request->header('X-Timezone') ?? $request->cookie('visitor_tz') ?? 'Asia/Dhaka',
                'country' => $this->detectCountry($request),
                'url' => substr($request->fullUrl(), 0, 255),
                'referer' => substr($referer, 0, 255),
                'visited_at' => now(),
            ];

            static $hasVisitorSessionCol = null;
            if ($hasVisitorSessionCol === null) {
                $hasVisitorSessionCol = Schema::hasColumn('visitor_logs', 'session_id');
            }
            if ($hasVisitorSessionCol) {
                $payload['session_id'] = $sessionId ? substr($sessionId, 0, 100) : null;
                $payload['page_type'] = $pageType;
                $payload['product_id'] = $productId;
                $payload['traffic_source'] = $trafficSource;
                $payload['utm_source'] = $utmSource ? substr($utmSource, 0, 80) : null;
                $payload['utm_campaign'] = $utmCampaign ? substr($utmCampaign, 0, 120) : null;
                $payload['funnel_stage'] = $funnelStage;
            }

            $logged = false;
            app()->terminating(function () use ($payload, &$logged) {
                if ($logged) {
                    return;
                }
                $logged = true;
                try {
                    VisitorLog::create($payload);
                } catch (\Throwable $e) {
                    logger()->error('Visitor tracking error: ' . $e->getMessage());
                }
            });
        } catch (\Throwable $e) {
            logger()->error('Visitor tracking error: ' . $e->getMessage());
        }

        return $response;
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function resolveAttribution(Request $request, string $referer): array
    {
        $utmSource = trim((string) $request->query('utm_source', '')) ?: null;
        $utmCampaign = trim((string) $request->query('utm_campaign', '')) ?: null;
        $fbclid = trim((string) $request->query('fbclid', ''));
        $gclid = trim((string) $request->query('gclid', ''));
        $ttclid = trim((string) $request->query('ttclid', ''));

        $srcLower = strtolower((string) $utmSource);
        $refHost = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?? ''));
        $ownHost = strtolower((string) $request->getHost());

        if ($fbclid !== '' || str_contains($srcLower, 'fb') || str_contains($srcLower, 'facebook') || str_contains($srcLower, 'meta')) {
            return ['Facebook Ads', $utmSource ?: 'facebook', $utmCampaign];
        }
        if (str_contains($srcLower, 'ig') || str_contains($srcLower, 'instagram') || str_contains($refHost, 'instagram.com')) {
            return ['Instagram', $utmSource ?: 'instagram', $utmCampaign];
        }
        if ($gclid !== '' || str_contains($srcLower, 'google') || str_contains($refHost, 'google.')) {
            return [$gclid !== '' ? 'Google Ads' : 'Google', $utmSource ?: 'google', $utmCampaign];
        }
        if ($ttclid !== '' || str_contains($srcLower, 'tiktok') || str_contains($refHost, 'tiktok.com')) {
            return ['TikTok', $utmSource ?: 'tiktok', $utmCampaign];
        }
        if (str_contains($refHost, 'facebook.com') || str_contains($refHost, 'fb.com') || str_contains($refHost, 'fb.me')) {
            return ['Facebook', $utmSource, $utmCampaign];
        }
        if (str_contains($refHost, 'whatsapp') || str_contains($refHost, 'wa.me') || str_contains($srcLower, 'whatsapp')) {
            return ['WhatsApp', $utmSource ?: 'whatsapp', $utmCampaign];
        }
        if ($refHost !== '' && $refHost !== $ownHost) {
            return ['Referral', $utmSource ?: $refHost, $utmCampaign];
        }

        return ['Direct', $utmSource, $utmCampaign];
    }

    /**
     * @return array{0: string, 1: ?int, 2: string}
     */
    private function classifyPage(Request $request): array
    {
        $path = trim($request->path(), '/');

        if ($path === '' || $path === '/') {
            return ['home', null, 'browse'];
        }
        if ($path === 'shop') {
            return ['shop', null, 'browse'];
        }
        if ($path === 'custom-combo') {
            return ['combo', null, 'view_product'];
        }
        if (str_starts_with($path, 'product/')) {
            $slug = substr($path, strlen('product/'));
            $productId = Product::where('slug', $slug)->value('id');
            return ['product', $productId ? (int) $productId : null, 'view_product'];
        }
        if ($path === 'cart') {
            return ['cart', null, 'add_to_cart'];
        }
        if ($path === 'checkout') {
            return ['checkout', null, 'initiate_checkout'];
        }
        if (str_starts_with($path, 'order/confirmation/')) {
            return ['confirmation', null, 'purchased'];
        }

        return ['other', null, 'browse'];
    }
}
