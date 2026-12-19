<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureMetaTrackingCookies
{
    /**
     * Ensure first-party Meta tracking identifiers (_fbp, _fbc, _ext_id) exist
     * on the very first HTTP request so server-side CAPI events (especially ViewContent
     * on ad landing pages) match the browser Pixel immediately.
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

        $response = $next($request);

        $secure = $request->isSecure();
        foreach ($cookiesToAttach as $c) {
            // HttpOnly MUST be false for _fbp and _fbc so fbevents.js can read/keep them in sync
            $response->headers->setCookie(
                cookie($c['name'], $c['value'], $c['minutes'], '/', null, $secure, false, false, 'Lax')
            );
        }

        return $response;
    }
}
