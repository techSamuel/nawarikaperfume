<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->encryptCookies(except: [
            '_fbp',
            '_fbc',
            '_ext_id',
            'visitor_tz',
            '_nwk_taste',
        ]);
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\EnsureMetaTrackingCookies::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackVisitorLog::class,
            \App\Http\Middleware\CheckBanned::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Uploaded files exceed the server maximum upload size (' . ini_get('post_max_size') . ').',
                ], 413);
            }

            return back()->with('error', 'Uploaded files are too large for the server limit (' . ini_get('post_max_size') . '). Please upload smaller images/videos.');
        });
    })->create();
