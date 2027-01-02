<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasskeyAuthController;
use App\Http\Controllers\Auth\PasskeyRecoveryController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\TombstoneController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\FeedAccountController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\Social\BlueskyClientController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

Route::get('/', [WelcomeController::class, 'index'])->name('home');

Route::get('site.webmanifest', function () {
    return response()->json([
        'name' => config('app.name', 'Bloom'),
        'short_name' => config('app.name', 'Bloom'),
        'icons' => [
            [
                'src' => Vite::asset('resources/icons/web-app-manifest-192x192.png'),
                'sizes' => '192x192',
                'type' => 'image/png',
            ],
            [
                'src' => Vite::asset('resources/icons/web-app-manifest-512x512.png'),
                'sizes' => '512x512',
                'type' => 'image/png',
            ],
            [
                'src' => Vite::asset('resources/icons/web-app-manifest-192x192.png'),
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ],
            [
                'src' => Vite::asset('resources/icons/web-app-manifest-512x512.png'),
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ],
        ],
        'theme_color' => '#ffffff',
        'background_color' => '#ffffff',
        'display' => 'standalone',
    ])->header('Content-Type', 'application/manifest+json');
})->name('manifest.webmanifest');

// Bluesky servers fetch these to check who Bloom is. The first address is Bloom's permanent ID
// there, so once people have connected, changing it disconnects them all. Bluesky's approval
// screen shows only the domain when the path is exactly this.
Route::get('oauth-client-metadata.json', [BlueskyClientController::class, 'metadata'])->name('bluesky.oauth.metadata');
Route::get('oauth/bluesky/jwks.json', [BlueskyClientController::class, 'jwks'])->name('bluesky.oauth.jwks');

Route::get('docs/{slug}', [DocsController::class, 'show'])->name('docs.show');

Route::middleware(['auth', 'passkey.exists'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('feed', [FeedController::class, 'index'])->name('feed');
    Route::get('feed/loop', [FeedController::class, 'loop'])->name('feed.loop');
    Route::get('feed/keep-up', [FeedController::class, 'keepUp'])->name('feed.keep-up');
    // Where Keep up lived when it was called Sequential.
    Route::permanentRedirect('feed/sequential', '/feed/keep-up');
    Route::get('feed/accounts/{account}', [FeedAccountController::class, 'show'])->name('feed.accounts.show');

    Route::get('auth/passkey/confirm/options', [PasskeyAuthController::class, 'confirmOptions'])
        ->name('passkey.confirm.options');
    Route::post('auth/passkey/confirm', [PasskeyAuthController::class, 'confirm'])
        ->name('passkey.confirm');
});

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->name('register.store');

    Route::get('recover', [PasskeyRecoveryController::class, 'create'])->name('passkey.recover');
    Route::post('recover', [PasskeyRecoveryController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('passkey.recover.store');
    Route::get('recover/sent', [PasskeyRecoveryController::class, 'sent'])->name('passkey.recover.sent');
    Route::get('recover/{token}', [PasskeyRecoveryController::class, 'setup'])
        ->middleware('throttle:10,1')
        ->name('passkey.recover.setup');

    Route::get('auth/passkey/options', [PasskeyAuthController::class, 'options'])
        ->name('passkey.auth.options');
    Route::post('auth/passkey/authenticate', [PasskeyAuthController::class, 'authenticate'])
        ->middleware('throttle:10,1')
        ->name('passkey.auth.authenticate');

    Route::get('account/archived', [TombstoneController::class, 'show'])
        ->middleware('throttle:10,1')
        ->name('tombstone.show');
    Route::delete('account/archived', [TombstoneController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('tombstone.destroy');
    Route::post('account/archived/resurrect', [TombstoneController::class, 'resurrect'])
        ->middleware('throttle:10,1')
        ->name('tombstone.resurrect');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

require __DIR__.'/settings.php';
