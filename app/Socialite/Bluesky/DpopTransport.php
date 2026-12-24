<?php

namespace App\Socialite\Bluesky;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sends requests signed with a session's own key (DPoP, RFC 9449).
 */
final class DpopTransport
{
    private const TIMEOUT = 15;

    /** Servers replace their nonces at least this often. */
    private const NONCE_LIFETIME = 300;

    /**
     * Post a form to an authorization server.
     *
     * @param  Closure(): array<string, string|null>  $fields  Called for each attempt, because
     *                                                         a client assertion can't be reused.
     */
    public static function post(SigningKey $key, string $url, Closure $fields): Response
    {
        return self::send($key, 'POST', $url, null, fn (PendingRequest $http) => $http->asForm()->post($url, $fields()));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public static function get(
        SigningKey $key,
        string $url,
        array $query,
        #[\SensitiveParameter] string $accessToken,
        int $timeout = self::TIMEOUT,
    ): Response {
        return self::send($key, 'GET', $url, $accessToken, fn (PendingRequest $http) => $http
            ->timeout($timeout)
            ->withToken($accessToken, 'DPoP')
            ->get($url, AtprotoQuery::encode($query)));
    }

    /**
     * @param  Closure(PendingRequest): Response  $attempt
     */
    private static function send(
        SigningKey $key,
        string $method,
        string $url,
        #[\SensitiveParameter] ?string $accessToken,
        Closure $attempt,
    ): Response {
        $nonceKey = 'bluesky-dpop-nonce:'.$key->thumbprint().':'.parse_url($url, PHP_URL_HOST);

        $try = function () use ($key, $method, $url, $accessToken, $attempt, $nonceKey): Response {
            $response = $attempt(Http::timeout(self::TIMEOUT)
                ->withoutRedirecting()
                ->acceptJson()
                ->withHeader('DPoP', self::proof($key, $method, $url, Cache::get($nonceKey), $accessToken)));

            if ($response->header('DPoP-Nonce') !== '') {
                Cache::put($nonceKey, $response->header('DPoP-Nonce'), self::NONCE_LIFETIME);
            }

            return $response;
        };

        $response = $try();

        return self::wantsNewNonce($response) ? $try() : $response;
    }

    private static function wantsNewNonce(Response $response): bool
    {
        // Authorization servers say so in the body, and an account's own server in the header.
        return $response->clientError() && (
            $response->json('error') === 'use_dpop_nonce'
            || str_contains($response->header('WWW-Authenticate'), 'use_dpop_nonce')
        );
    }

    private static function proof(
        SigningKey $key,
        string $method,
        string $url,
        ?string $nonce,
        #[\SensitiveParameter] ?string $accessToken,
    ): string {
        return $key->sign(array_filter([
            'jti' => Str::random(40),
            'htm' => $method,
            'htu' => $url,
            'iat' => now()->timestamp,
            'nonce' => $nonce,
            'ath' => $accessToken === null
                ? null
                : rtrim(strtr(base64_encode(hash('sha256', $accessToken, true)), '+/', '-_'), '='),
        ], fn (mixed $claim): bool => $claim !== null), ['typ' => 'dpop+jwt', 'jwk' => $key->publicJwk()]);
    }
}
