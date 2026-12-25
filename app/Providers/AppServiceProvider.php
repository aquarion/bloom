<?php

namespace App\Providers;

use App\Contracts\HostResolver;
use App\Enums\Role;
use App\Models\Passkey;
use App\Models\User;
use App\Services\Bluesky\ServerCheck;
use App\Services\Dns\DnsHostResolver;
use App\Services\Feed\FeedDemoFixtures;
use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskyException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);

        // Every server an account points at gets the same checks as one typed in by hand.
        $this->app->bind(AccountResolver::class, fn (): AccountResolver => new AccountResolver(function (string $url): void {
            try {
                app(ServerCheck::class)->assertSafe($url);
            } catch (ConnectionException $exception) {
                throw new BlueskyException($exception->getMessage(), previous: $exception);
            }
        }));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // laravel/passkeys is a transitive dep of fortify that auto-discovers and registers
        // its own routes + route model binding; suppress both so our own take precedence.
        if (class_exists(Passkeys::class)) {
            Passkeys::ignoreRoutes();
        }
        Route::model('passkey', Passkey::class);

        // Forces HTTPS for generated URLs (signed links, WebAuthn RP origin, etc.)
        // whenever APP_URL says the app is actually served over it — true for
        // production, and also true for local dev behind the Cloudflare tunnel
        // (see docker/cloudflared), which plain http://localhost dev isn't. The
        // environment('production') fallback is a floor for a misconfigured
        // APP_URL in a non-local deploy, matching this check's previous behaviour
        // of always forcing HTTPS outside 'local'.
        if (str_starts_with(config('app.url'), 'https://') || $this->app->environment('production')) {
            \URL::forceScheme('https');
        }

        // Nothing this app calls out to legitimately needs redirect-following, and
        // several calls (Mastodon/Bluesky connect + every feed fetch) hit a host the
        // user supplied. SafeInstanceUrl validates that host up front, but a 3xx
        // response from it would otherwise let Guzzle silently follow the request
        // somewhere that was never checked.
        Http::globalOptions(['allow_redirects' => false]);

        // Opt-in, local-only fixture feed for previewing the feed UI without a real
        // connected account — see App\Services\Feed\FeedDemoFixtures.
        if ($this->app->environment('local') && config('feed.demo_mode')) {
            $this->app->make(FeedDemoFixtures::class)->register();
        }

        $this->configureDefaults();
        $this->configureGates();
        $this->configureHealthChecks();
    }

    /**
     * Make /health fail when a required service is unreachable.
     */
    protected function configureHealthChecks(): void
    {
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');
            Cache::put('health-check', true, 10);
        });
    }

    /**
     * Configure authorization gates.
     */
    protected function configureGates(): void
    {
        Gate::define('admin', fn (User $user) => $user->hasRole(Role::Admin));
        Gate::define('subscriber', fn (User $user) => $user->hasRole(Role::Subscriber));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
