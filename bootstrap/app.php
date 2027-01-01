<?php

use App\Http\Middleware\EnsurePasskeyConfirmed;
use App\Http\Middleware\EnsurePasskeyExists;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordUserActivity;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/health',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'passkey.exists' => EnsurePasskeyExists::class,
            'passkey.confirmed' => EnsurePasskeyConfirmed::class,
        ]);

        $middleware->encryptCookies(except: ['appearance', 'feed_mode', 'sidebar_state']);

        $middleware->web(append: [
            RecordUserActivity::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // Capped because nginx answers 502 when response headers outgrow its 4 KB buffer,
            // which one entry per JS chunk did on the connections page. The rest are still
            // preloaded by tags in the HTML.
            AddLinkHeadersForPreloadedAssets::using(8),
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Rejected forms are kept in the session until the next page. Bloom tells people it
        // doesn't save app passwords, so they can't be part of that.
        $exceptions->dontFlash('app_password'); // pragma: allowlist secret
    })->create();
