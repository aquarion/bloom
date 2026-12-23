<?php

namespace App\Services\Mastodon;

use App\Services\OAuth\OAuthClientFactory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use League\OAuth2\Client\Provider\AbstractProvider;

class MastodonOAuthService
{
    private const SCOPES = 'read:statuses read:accounts read:follows';

    public function __construct(private OAuthClientFactory $clients = new OAuthClientFactory) {}

    public function getAuthorizeUrl(string $instance, string $redirectUri): string
    {
        $response = Http::timeout(15)->post("{$instance}/api/v1/apps", [
            'client_name' => 'Bloom',
            'redirect_uris' => $redirectUri,
            'scopes' => self::SCOPES,
            'website' => config('app.url'),
        ])->throw()->json();

        $this->storeCredentials($instance, $response['client_id'], $response['client_secret']);

        $client = $this->client(
            $instance,
            $response['client_id'],
            $response['client_secret'],
            $redirectUri,
            usePkce: $this->supportsPkce($instance),
        );

        // approval_prompt is a Google setting that the library adds by default.
        $authorizeUrl = $client->getAuthorizationUrl(['approval_prompt' => null]);

        session([
            'mastodon_oauth_state' => $client->getState(),
            'mastodon_oauth_code_verifier' => $client->getPkceCode(),
        ]);

        return $authorizeUrl;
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

    public function exchangeCode(
        string $instance,
        string $code,
        string $clientId,
        string $clientSecret,
        string $redirectUri,
        ?string $codeVerifier = null,
    ): array {
        $client = $this->client($instance, $clientId, $clientSecret, $redirectUri);

        if ($codeVerifier !== null) {
            $client->setPkceCode($codeVerifier);
        }

        $token = $client->getAccessToken('authorization_code', [
            'code' => $code,
            'scope' => self::SCOPES,
        ]);

        $accountResponse = Http::timeout(15)->withToken($token->getToken())
            ->get("{$instance}/api/v1/accounts/verify_credentials")
            ->throw()->json();

        $host = parse_url($instance, PHP_URL_HOST)
            ?: throw new \InvalidArgumentException("Cannot extract host from instance URL: {$instance}");

        return [
            'access_token' => $token->getToken(),
            'handle' => "@{$accountResponse['acct']}@{$host}",
        ];
    }

    private function client(
        string $instance,
        string $clientId,
        string $clientSecret,
        string $redirectUri,
        bool $usePkce = false,
    ): AbstractProvider {
        return $this->clients->make(
            authorizeUrl: "{$instance}/oauth/authorize",
            tokenUrl: "{$instance}/oauth/token",
            clientId: $clientId,
            clientSecret: $clientSecret,
            redirectUri: $redirectUri,
            scopes: explode(' ', self::SCOPES),
            usePkce: $usePkce,
        );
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

        return is_array($methods) && in_array(AbstractProvider::PKCE_METHOD_S256, $methods, true);
    }
}
