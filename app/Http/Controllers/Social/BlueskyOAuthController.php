<?php

namespace App\Http\Controllers\Social;

use App\Enums\ProviderType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Social\Concerns\CompletesOAuthConnections;
use App\Models\SocialAccount;
use App\Services\Bluesky\AccountSessionStore;
use App\Services\Bluesky\BlueskyOAuth;
use App\Socialite\Bluesky\BlueskyException;
use App\Socialite\Bluesky\BlueskySession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class BlueskyOAuthController extends Controller
{
    use CompletesOAuthConnections;

    public function __construct(private BlueskyOAuth $oauth) {}

    public function redirect(Request $request): Response
    {
        $request->validate(['handle' => 'required|string']);

        return $this->startSignIn($request->input('handle'));
    }

    /**
     * Reconnect an account, or move it from an app password to OAuth.
     */
    public function redirectReauth(SocialAccount $account): Response
    {
        Gate::authorize('update', $account);
        abort_if($account->provider !== ProviderType::Bluesky || $account->feed_type !== 'home', 403);

        return $this->startSignIn($account->blueskyDid() ?? (string) $account->handle);
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->oauth->isConfigured()) {
            return $this->connectionStatus(ProviderType::Bluesky, 'sign-in-failed');
        }

        try {
            $session = $this->finishSignIn(fn (): BlueskySession => $this->oauth->provider()->user()->session);

            return $this->connect($request, $session);
        } catch (BlueskyException|ConnectionException|RequestException $exception) {
            if ($request->input('error') === 'access_denied') {
                return $this->connectionStatus(ProviderType::Bluesky, 'cancelled');
            }

            report($exception);

            return $this->connectionStatus(ProviderType::Bluesky, 'sign-in-failed');
        }
    }

    /**
     * The driver only accepts an answer for the account the sign-in was started for, so the
     * DID alone says which connection this is. There's no need to remember which one someone
     * asked to reconnect.
     */
    private function connect(Request $request, BlueskySession $session): RedirectResponse
    {
        $handle = "@{$session->handle}";
        $connection = [
            'instance_url' => $session->pds,
            'handle' => $handle,
            'did' => $session->did,
            'oauth_session' => $session->toArray(),
            'access_token' => null,
            'token_secret' => null,
            'auth_failed_at' => null,
        ];

        $account = SocialAccount::findBluesky($request->user(), $session->did, $handle);

        if ($account === null) {
            $request->user()->socialAccounts()->create(['provider' => ProviderType::Bluesky, ...$connection]);

            return $this->connectionStatus(ProviderType::Bluesky, 'connected');
        }

        $status = $account->usesBlueskyOAuth() ? 'reconnected' : 'converted';

        // Locked so that a refresh already under way can't put the old sign-in back.
        (new AccountSessionStore($account))->withLock(fn () => $account->update($connection));

        return $this->connectionStatus(ProviderType::Bluesky, $status);
    }

    private function startSignIn(string $account): Response
    {
        if (! $this->oauth->isConfigured()) {
            throw ValidationException::withMessages([
                'handle' => 'Signing in with Bluesky isn\'t set up here. Use an app password instead.',
            ]);
        }

        try {
            $url = $this->oauth->provider()->forAccount($account)->redirect()->getTargetUrl();
        } catch (BlueskyException $exception) {
            throw ValidationException::withMessages(['handle' => $exception->getMessage()]);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'handle' => "Could not start signing in on that account's server. Please try again.",
            ]);
        }

        return Inertia::location($url);
    }
}
