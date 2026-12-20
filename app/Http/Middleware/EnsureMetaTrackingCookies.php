<?php

namespace App\Http\Middleware;

use App\Jobs\SendFacebookCapiEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureMetaTrackingCookies
{
    /**
     * Ensure first-party Meta tracking identifiers (_fbp, _fbc, _ext_id) exist
     * on the very first HTTP request and fire deduplicated server-side PageView CAPI
     * events for eligible HTML storefront GET requests.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nowMs = (int) round(microtime(true) * 1000);
        $cookiesToAttach = [];

        // 1. Browser ID (_fbp): fb.1.{timestamp_ms}.{random_10_digits}
        $fbp = $request->cookie('_fbp');
        if (empty($fbp) || !str_starts_with((string) $fbp, 'fb.')) {
            $fbp = 'fb.1.' . $nowMs . '.' . random_int(1000000000, 9999999999);
            $request->cookies->set('_fbp', $fbp);
            $cookiesToAttach[] = ['name' => '_fbp', 'value' => $fbp, 'minutes' => 60 * 24 * 90];
        }

        // 2. Click ID (_fbc): fb.1.{timestamp_ms}.{fbclid}
        $fbclid = trim((string) ($request->query('fbclid') ?? ''));
        if ($fbclid !== '') {
            $fbc = 'fb.1.' . $nowMs . '.' . $fbclid;
            $request->cookies->set('_fbc', $fbc);
            if ($request->hasSession()) {
                $request->session()->put('fbclid', $fbclid);
                $request->session()->put('fbc', $fbc);
            }
            $cookiesToAttach[] = ['name' => '_fbc', 'value' => $fbc, 'minutes' => 60 * 24 * 90];
        }

        // 3. Persistent External ID (_ext_id) for anonymous + logged-in match coverage
        $extId = $request->cookie('_ext_id');
        if (empty($extId)) {
            $extId = 'v_' . Str::lower(Str::random(24));
            $request->cookies->set('_ext_id', $extId);
            $cookiesToAttach[] = ['name' => '_ext_id', 'value' => $extId, 'minutes' => 60 * 24 * 365];
        }

        $request->attributes->set('meta_fbp', $fbp);
        $request->attributes->set('meta_ext_id', $extId);
        if ($fbclid !== '') {
            $request->attributes->set('meta_fbc', $request->cookies->get('_fbc'));
        }

        // Generate shared PageView event_id for eligible HTML storefront GET requests
        $shouldFirePageView = $this->shouldFirePageView($request);
        $pageViewEventId = null;
        if ($shouldFirePageView) {
            $pageViewEventId = 'pv_' . bin2hex(random_bytes(8));
            $request->attributes->set('meta_pageview_event_id', $pageViewEventId);
        }

        $response = $next($request);

        $secure = $request->isSecure();
        foreach ($cookiesToAttach as $c) {
            // HttpOnly MUST be false for _fbp and _fbc so fbevents.js can read/keep them in sync
            $response->headers->setCookie(
                cookie($c['name'], $c['value'], $c['minutes'], '/', null, $secure, false, false, 'Lax')
            );
        }

        if (
            $shouldFirePageView
            && $pageViewEventId
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type', ''), 'text/html')
        ) {
            SendFacebookCapiEvent::send('PageView', [], [], $pageViewEventId);
        }

        return $response;
    }

    private function shouldFirePageView(Request $request): bool
    {
        if (!$request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return false;
        }

        if ($request->is('admin', 'admin/*', 'api/*', 'webhooks/*', 'cart/*', 'checkout/sidebar', 'sitemap.xml', 'robots.txt', 'facebook-catalog.xml', 'clear-cache', 'run-*')) {
            return false;
        }

        $ua = (string) $request->userAgent();
        if ($ua !== '' && preg_match('/bot|crawl|spider|slurp|facebookexternalhit|meta-externalagent|whatsapp|bingpreview|lighthouse|pagespeed|gtmetrix|headlesschrome/i', $ua)) {
            return false;
        }

        return true;
    }
}
