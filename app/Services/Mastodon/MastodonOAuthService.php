<?php

namespace App\Services\Mastodon;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User;

class MastodonOAuthService
{
    public function getAuthorizeUrl(string $instance, string $redirectUri): string
    {
        $response = Http::timeout(15)->post("{$instance}/api/v1/apps", [
            'client_name' => 'Bloom',
            'redirect_uris' => $redirectUri,
            'scopes' => implode(' ', MastodonProvider::SCOPES),
            'website' => config('app.url'),
        ])->throw()->json();

        $this->storeCredentials($instance, $response['client_id'], $response['client_secret']);

        // A verifier left by an earlier attempt would be sent to a server that never saw its challenge.
        session()->forget('code_verifier');

        $provider = $this->provider($instance, $redirectUri);

        if ($this->supportsPkce($instance)) {
            $provider->enablePKCE();
        }

        return $provider->redirect()->getTargetUrl();
    }

    /**
     * Finish signing in, using the code and state in the current request.
     *
     * @return array{access_token: string, handle: string}
     */
    public function completeSignIn(string $instance, string $redirectUri): array
    {
        $provider = $this->provider($instance, $redirectUri);

        if (session()->has('code_verifier')) {
            $provider->enablePKCE();
        }

        /** @var User $user */
        $user = $provider->user();

        return [
            'access_token' => $user->token,
            'handle' => $user->getNickname(),
        ];
    }

    public function storeCredentials(string $instance, string $clientId, string $clientSecret): void
    {
        session([
            "mastodon_client_id_{$instance}" => $clientId,
            "mastodon_client_secret_{$instance}" => $clientSecret,
        ]);
    }

    public function getStoredCredentials(string $instance): array
    {
        return [
            'client_id' => session("mastodon_client_id_{$instance}"),
            'client_secret' => session("mastodon_client_secret_{$instance}"),
        ];
    }

    /**
     * Built by hand because Socialite's configured drivers expect one fixed client, and
     * Bloom registers a client with each server.
     */
    private function provider(string $instance, string $redirectUri): MastodonProvider
    {
        /** @var MastodonProvider $provider */
        $provider = Socialite::buildProvider(MastodonProvider::class, [
            ...$this->getStoredCredentials($instance),
            'redirect' => $redirectUri,
        ]);

        return $provider->onInstance($instance);
    }

    /**
     * Mastodon 4.3 added both PKCE and the metadata document that advertises it, so a
     * server without a usable document is treated as not supporting PKCE.
     */
    private function supportsPkce(string $instance): bool
    {
        try {
            $response = Http::timeout(5)->get("{$instance}/.well-known/oauth-authorization-server");
        } catch (ConnectionException) {
            return false;
        }

        $methods = $response->successful() ? $response->json('code_challenge_methods_supported') : null;

        return is_array($methods) && in_array('S256', $methods, true);
    }
}
