<?php

namespace App\Http\Middleware;

use App\Jobs\SendFacebookCapiEvent;
use App\Models\VisitorLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        // Skip logging for AJAX, API, feeds, sitemaps, and utility endpoints
        if (
            $request->ajax()
            || $request->expectsJson()
            || $request->is('api/*', 'webhooks/*', 'cart/*', 'checkout/sidebar', 'sitemap.xml', 'robots.txt', 'facebook-catalog.xml', 'clear-cache', 'run-*')
        ) {
            return $response;
        }

        $userAgent = (string) $request->header('User-Agent', '');
        if ($userAgent !== '' && preg_match('/bot|crawl|spider|slurp|facebookexternalhit|meta-externalagent|whatsapp|bingpreview|lighthouse|pagespeed|gtmetrix|headlesschrome/i', $userAgent)) {
            return $response;
        }

        try {
            $ip = SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip();

            // Session throttling: avoid logging identical path visit from same IP within 2 minutes
            $cacheKey = 'visitor_log_' . md5($ip . '_' . $request->path());
            if (cache()->has($cacheKey)) {
                return $response;
            }
            cache()->put($cacheKey, true, now()->addMinutes(2));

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
                'referer' => substr((string) $request->header('referer', ''), 0, 255),
                'visited_at' => now(),
            ];

            app()->terminating(function () use ($payload) {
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
}
