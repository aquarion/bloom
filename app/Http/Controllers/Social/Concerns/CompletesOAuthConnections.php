<?php

namespace App\Http\Controllers\Social\Concerns;

use App\Enums\ProviderType;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The parts of an OAuth connection that don't depend on the provider: checking state on
 * the way back, then reconnecting an account, spotting a duplicate, or adding a new one.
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
     * Validates the callback and returns its authorization code.
     */
    protected function authorizationCode(Request $request, ProviderType $provider): string
    {
        $request->validate(['code' => 'required|string', 'state' => 'required|string']);

        $expectedState = session()->pull($provider->value.'_oauth_state');

        if (! $expectedState || ! hash_equals($expectedState, $request->input('state'))) {
            abort(422, 'Invalid OAuth state.');
        }

        return $request->input('code');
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

    private function connectionStatus(ProviderType $provider, string $status): RedirectResponse
    {
        return redirect()->route('connections.edit')
            ->with('status', "{$provider->value}-{$status}");
    }
}
