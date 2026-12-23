<?php

namespace App\Services\OAuth;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\GenericProvider;

/**
 * Builds the OAuth client shared by every provider that people connect through OAuth.
 */
class OAuthClientFactory
{
    private const TIMEOUT = 15;

    /**
     * @param  array<int, string>  $scopes
     * @param  bool  $usePkce  Adds an S256 challenge to the authorize URL. Read the verifier
     *                         from the client's getPkceCode() and keep it for the exchange.
     */
    public function make(
        string $authorizeUrl,
        string $tokenUrl,
        string $clientId,
        string $clientSecret,
        string $redirectUri,
        array $scopes,
        bool $usePkce = false,
    ): AbstractProvider {
        return new GenericProvider([
            'urlAuthorize' => $authorizeUrl,
            'urlAccessToken' => $tokenUrl,
            // Required by the library, but Bloom looks accounts up itself.
            'urlResourceOwnerDetails' => '',
            'clientId' => $clientId,
            'clientSecret' => $clientSecret,
            'redirectUri' => $redirectUri,
            'scopes' => $scopes,
            'scopeSeparator' => ' ',
            'pkceMethod' => $usePkce ? AbstractProvider::PKCE_METHOD_S256 : null,
        ], [
            // Laravel's handler stack keeps Http::fake() and HTTP events working. The
            // timeouts have to be set here because the library sends requests directly.
            'httpClient' => new Client([
                'handler' => Http::createPendingRequest()->buildHandlerStack(),
                'timeout' => self::TIMEOUT,
                'connect_timeout' => self::TIMEOUT,
            ]),
        ]);
    }
}
