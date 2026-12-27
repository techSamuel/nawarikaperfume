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
            [$trafficSource, $utmSource, $utmCampaign, $isFreshAdClick] = $this->resolveAttribution($request, $referer, $userAgent);

            // Persist attribution in session for multi-page journeys (fresh ad clicks override previous source)
            if ($request->hasSession()) {
                $existingSource = $request->session()->get('visitor_traffic_source');
                if ($isFreshAdClick || !$existingSource || ($existingSource === 'Direct' && $trafficSource !== 'Direct')) {
                    $request->session()->put('visitor_traffic_source', $trafficSource);
                    if ($utmSource) {
                        $request->session()->put('visitor_utm_source', $utmSource);
                    }
                    if ($utmCampaign) {
                        $request->session()->put('visitor_utm_campaign', $utmCampaign);
                    }
                } else {
                    if ($utmSource && !$request->session()->has('visitor_utm_source')) {
                        $request->session()->put('visitor_utm_source', $utmSource);
                    }
                    if ($utmCampaign && !$request->session()->has('visitor_utm_campaign')) {
                        $request->session()->put('visitor_utm_campaign', $utmCampaign);
                    }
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
     * Detect paid ads, organic search/social, messaging apps, in-app webviews, and external referrals.
     *
     * @return array{0: string, 1: ?string, 2: ?string, 3: bool}
     */
    private function resolveAttribution(Request $request, string $referer, string $userAgent = ''): array
    {
        $utmSource = trim((string) $request->query('utm_source', '')) ?: null;
        $utmMedium = trim((string) $request->query('utm_medium', '')) ?: null;
        $utmCampaign = trim((string) $request->query('utm_campaign', '')) ?: null;

        // Ad platform click IDs (including iOS privacy-safe gbraid/wbraid & Google PMax gad_source)
        $gclid = trim((string) $request->query('gclid', ''));
        $gbraid = trim((string) $request->query('gbraid', ''));
        $wbraid = trim((string) $request->query('wbraid', ''));
        $gadSource = trim((string) $request->query('gad_source', ''));
        $srsltid = trim((string) $request->query('srsltid', ''));
        $fbclid = trim((string) $request->query('fbclid', ''));
        $ttclid = trim((string) $request->query('ttclid', ''));
        $msclkid = trim((string) $request->query('msclkid', ''));
        $sccid = trim((string) ($request->query('sccid') ?? $request->query('ScCid', '')));
        $twclid = trim((string) $request->query('twclid', ''));
        $epik = trim((string) $request->query('epik', ''));
        $liFatId = trim((string) $request->query('li_fat_id', ''));

        $srcLower = strtolower((string) $utmSource);
        $medLower = strtolower((string) $utmMedium);
        $uaLower = strtolower($userAgent);
        $isPaidMedium = $medLower !== '' && (bool) preg_match(
            '/^(cpc|ppc|paid|paidsocial|paid_social|paid-social|paidsearch|paid_search|paid-search|cpm|display|retargeting|shopping|pmax|ads|ad|sponsored|banner|video_ad)$/',
            $medLower
        );

        $refHostRaw = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?? ''));
        $refHost = preg_replace('/^www\./', '', $refHostRaw);
        $ownHost = preg_replace('/^www\./', '', strtolower((string) $request->getHost()));
        $isExternalRef = $refHost !== '' && $refHost !== $ownHost && !str_ends_with($refHost, '.' . $ownHost);

        // 1. Google Ads (gclid, iOS gbraid/wbraid, PMax/Search gad_source, or paid Google UTM)
        $hasGoogleAdClick = $gclid !== '' || $gbraid !== '' || $wbraid !== '' || $gadSource !== '';
        $isGoogleSource = str_contains($srcLower, 'google') || str_contains($srcLower, 'adwords') || $srcLower === 'gads' || str_contains($refHost, 'google.');
        if (
            $hasGoogleAdClick
            || in_array($srcLower, ['google_ads', 'googleads', 'google-ads', 'adwords', 'gads'], true)
            || ($isPaidMedium && $isGoogleSource)
        ) {
            return ['Google Ads', $utmSource ?: 'google', $utmCampaign, true];
        }

        // 2. Google Shopping Free Product Listings (Merchant Center srsltid)
        if ($srsltid !== '') {
            return ['Google Shopping', $utmSource ?: 'google_shopping', $utmCampaign, true];
        }

        // 3. TikTok Ads vs Organic TikTok
        $isTikTok = str_contains($srcLower, 'tiktok') || str_contains($refHost, 'tiktok.com');
        if ($ttclid !== '' || in_array($srcLower, ['tiktok_ads', 'tiktokads', 'tiktok-ads'], true) || ($isPaidMedium && $isTikTok)) {
            return ['TikTok Ads', $utmSource ?: 'tiktok', $utmCampaign, true];
        }
        if ($isTikTok) {
            return ['TikTok', $utmSource ?: 'tiktok', $utmCampaign, false];
        }

        // 4. Instagram Ads vs Organic Instagram (checked before Facebook Ads so IG ads with fbclid credit Instagram Ads)
        $isInstagram = $srcLower === 'ig'
            || str_contains($srcLower, 'instagram')
            || str_contains($refHost, 'instagram.com')
            || str_contains($refHost, 'ig.me')
            || str_contains($uaLower, 'instagram');
        if ($isInstagram) {
            $isIgPaid = $fbclid !== '' || $isPaidMedium || str_contains($srcLower, 'ig_ad') || str_contains($srcLower, 'instagram_ad');
            return [$isIgPaid ? 'Instagram Ads' : 'Instagram', $utmSource ?: 'instagram', $utmCampaign, $isIgPaid];
        }

        // 5. Facebook Ads vs Organic Facebook
        $isFbUtm = $srcLower === 'fb' || str_contains($srcLower, 'facebook') || str_contains($srcLower, 'meta');
        $isFbRef = str_contains($refHost, 'facebook.com') || str_contains($refHost, 'fb.com') || str_contains($refHost, 'fb.me');
        if ($fbclid !== '' || ($isFbUtm && $medLower !== 'organic') || ($isPaidMedium && $isFbRef)) {
            return ['Facebook Ads', $utmSource ?: 'facebook', $utmCampaign, true];
        }
        if ($isFbRef || $isFbUtm) {
            return ['Facebook', $utmSource ?: 'facebook', $utmCampaign, false];
        }

        // 6. YouTube Ads vs Organic YouTube
        $isYouTube = $srcLower === 'yt' || str_contains($srcLower, 'youtube') || str_contains($refHost, 'youtube.com') || $refHost === 'youtu.be';
        if ($isYouTube) {
            return [$isPaidMedium ? 'YouTube Ads' : 'YouTube', $utmSource ?: 'youtube', $utmCampaign, $isPaidMedium];
        }

        // 7. Bing / Microsoft Ads vs Bing Organic
        $isBing = str_contains($srcLower, 'bing') || str_contains($srcLower, 'microsoft') || str_contains($refHost, 'bing.com');
        if ($msclkid !== '' || ($isPaidMedium && $isBing)) {
            return ['Bing Ads', $utmSource ?: 'bing', $utmCampaign, true];
        }
        if ($isBing) {
            return ['Bing', $utmSource ?: 'bing', $utmCampaign, false];
        }

        // 8. Google Organic Search
        if ($isGoogleSource) {
            return ['Google', $utmSource ?: 'google', $utmCampaign, false];
        }

        // 9. Messenger & WhatsApp
        if (str_contains($srcLower, 'messenger') || str_contains($refHost, 'messenger.com') || $refHost === 'm.me') {
            return ['Messenger', $utmSource ?: 'messenger', $utmCampaign, false];
        }
        if (str_contains($srcLower, 'whatsapp') || str_contains($refHost, 'whatsapp') || $refHost === 'wa.me') {
            return ['WhatsApp', $utmSource ?: 'whatsapp', $utmCampaign, false];
        }

        // 10. Other Social & Ad Platforms (Snapchat, X/Twitter, Pinterest, LinkedIn)
        if ($sccid !== '' || str_contains($srcLower, 'snapchat') || str_contains($refHost, 'snapchat.com')) {
            $paid = $sccid !== '' || $isPaidMedium;
            return [$paid ? 'Snapchat Ads' : 'Snapchat', $utmSource ?: 'snapchat', $utmCampaign, $paid];
        }
        if ($twclid !== '' || $srcLower === 'x' || str_contains($srcLower, 'twitter') || $refHost === 't.co' || str_contains($refHost, 'twitter.com') || $refHost === 'x.com') {
            $paid = $twclid !== '' || $isPaidMedium;
            return [$paid ? 'X Ads' : 'X (Twitter)', $utmSource ?: 'twitter', $utmCampaign, $paid];
        }
        if ($epik !== '' || str_contains($srcLower, 'pinterest') || str_contains($refHost, 'pinterest.')) {
            $paid = $epik !== '' || $isPaidMedium;
            return [$paid ? 'Pinterest Ads' : 'Pinterest', $utmSource ?: 'pinterest', $utmCampaign, $paid];
        }
        if ($liFatId !== '' || str_contains($srcLower, 'linkedin') || str_contains($refHost, 'linkedin.com') || $refHost === 'lnkd.in') {
            $paid = $liFatId !== '' || $isPaidMedium;
            return [$paid ? 'LinkedIn Ads' : 'LinkedIn', $utmSource ?: 'linkedin', $utmCampaign, $paid];
        }

        // 11. Email, SMS & Alternative Search Engines
        if ($medLower === 'email' || $srcLower === 'email' || $srcLower === 'newsletter') {
            return ['Email', $utmSource ?: 'email', $utmCampaign, false];
        }
        if ($medLower === 'sms' || $srcLower === 'sms') {
            return ['SMS', $utmSource ?: 'sms', $utmCampaign, false];
        }
        if (str_contains($refHost, 'duckduckgo.com')) {
            return ['DuckDuckGo', $utmSource ?: 'duckduckgo', $utmCampaign, false];
        }
        if (str_contains($refHost, 'yahoo.com')) {
            return ['Yahoo', $utmSource ?: 'yahoo', $utmCampaign, false];
        }
        if (str_contains($refHost, 'yandex.')) {
            return ['Yandex', $utmSource ?: 'yandex', $utmCampaign, false];
        }

        // 12. Any other tagged Paid Ad campaign
        if ($isPaidMedium && $utmSource) {
            return ['Paid Ads', $utmSource, $utmCampaign, true];
        }

        // 13. Any external referring domain (or custom utm_source)
        if ($isExternalRef) {
            return ['Referral', $utmSource ?: $refHost, $utmCampaign, false];
        }
        if ($utmSource) {
            return ['Referral', $utmSource, $utmCampaign, false];
        }

        // 14. In-App Mobile Browser Fallback (when iOS/Android strips Referer header)
        if ($uaLower !== '') {
            if (str_contains($uaLower, 'bytedancewebview') || str_contains($uaLower, 'musical_ly') || str_contains($uaLower, 'tiktok')) {
                return ['TikTok', 'tiktok_app', $utmCampaign, false];
            }
            if (str_contains($uaLower, 'messenger') || str_contains($uaLower, 'orca-android')) {
                return ['Messenger', 'messenger_app', $utmCampaign, false];
            }
            if (str_contains($uaLower, 'fban') || str_contains($uaLower, 'fbav') || str_contains($uaLower, 'fb_iab')) {
                return ['Facebook', 'facebook_app', $utmCampaign, false];
            }
        }

        return ['Direct', null, $utmCampaign, false];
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
