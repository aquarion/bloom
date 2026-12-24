<?php

namespace App\Http\Controllers\Social\Concerns;

use App\Enums\ProviderType;
use App\Models\SocialAccount;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * The parts of an OAuth connection that don't depend on the provider: rejecting a bad
 * callback, then reconnecting an account, spotting a duplicate, or adding a new one.
 * Session keys and status messages are prefixed with the provider's name.
 */
trait CompletesOAuthConnections
{
    protected function rememberReconnect(SocialAccount $account): void
    {
        session([$account->provider->value.'_reauth_account_id' => $account->id]);
    }

    protected function forgetReconnect(ProviderType $provider): void
    {
        session()->forget($provider->value.'_reauth_account_id');
    }

    /**
     * Runs the provider's Socialite sign-in, which verifies the state.
     *
     * @template T
     *
     * @param  Closure(): T  $signIn
     * @return T
     */
    protected function finishSignIn(Closure $signIn): mixed
    {
        try {
            return $signIn();
        } catch (InvalidStateException) {
            abort(422, 'Invalid OAuth state.');
        }
    }

    /**
     * @param  array{access_token: string, handle: string}  $credentials
     */
    protected function completeConnection(
        Request $request,
        ProviderType $provider,
        string $instance,
        array $credentials,
    ): RedirectResponse {
        $reAuthAccountId = session()->pull($provider->value.'_reauth_account_id');

        if ($reAuthAccountId) {
            // Scope to provider + instance to prevent a stale key updating the wrong account
            $account = $request->user()->socialAccounts()
                ->where('provider', $provider)
                ->where('instance_url', $instance)
                ->find($reAuthAccountId);

            if ($account) {
                $account->update([...$credentials, 'auth_failed_at' => null]);

                return $this->connectionStatus($provider, 'reconnected');
            }
        }

        $exists = SocialAccount::existsFor(
            $request->user(),
            $provider,
            instanceUrl: $instance,
            handle: $credentials['handle'],
        );

        if ($exists) {
            return $this->connectionStatus($provider, 'already-connected');
        }

        $request->user()->socialAccounts()->create([
            'provider' => $provider,
            'instance_url' => $instance,
            ...$credentials,
        ]);

        return $this->connectionStatus($provider, 'connected');
    }

    protected function connectionStatus(ProviderType $provider, string $status): RedirectResponse
    {
        return redirect()->route('connections.edit')
            ->with('status', "{$provider->value}-{$status}");
    }
}
