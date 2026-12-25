<?php

namespace App\Socialite\Bluesky;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * Makes requests for one connected account, refreshing its session when needed.
 */
final readonly class BlueskyClient
{
    /** Refresh this long before a token expires, so it can't expire on the way. */
    private const EXPIRY_MARGIN = 30;

    public function __construct(
        private ClientConfig $config,
        private AccountResolver $resolver,
        private SessionStore $store,
    ) {}

    /**
     * Call a read endpoint on the account's own server. HTTP errors are returned, not thrown.
     *
     * @param  array<string, mixed>  $query
     * @param  int  $timeout  In seconds, for each attempt.
     */
    public function get(string $method, array $query = [], int $timeout = 15): Response
    {
        $session = $this->session();

        if ($session->expiresWithin(self::EXPIRY_MARGIN)) {
            $session = $this->refresh($session);
        }

        $response = $this->send($session, $method, $query, $timeout);

        return $this->tokenWasRejected($response)
            ? $this->send($this->refresh($session), $method, $query, $timeout)
            : $response;
    }

    /**
     * Get new tokens, unless another process already replaced the ones in $stale.
     */
    public function refresh(?BlueskySession $stale = null): BlueskySession
    {
        $stale ??= $this->session();

        return $this->store->withLock(function () use ($stale): BlueskySession {
            $current = $this->session();

            if ($current->refreshToken !== $stale->refreshToken) {
                return $current;
            }

            $tokens = (new TokenEndpoint($this->config))->request(
                $this->resolver->authorizationServer($current->issuer)->tokenEndpoint,
                $current->issuer,
                SigningKey::fromPem($current->key),
                $current->did,
                ['grant_type' => 'refresh_token', 'refresh_token' => $current->refreshToken],
            );

            $refreshed = $current->withTokens($tokens);
            $this->store->save($refreshed);

            return $refreshed;
        });
    }

    /**
     * Forget the session, and end it on the server too if possible. Someone disconnecting an
     * account shouldn't be stopped by its server being down, so failures are only reported.
     *
     * @return bool Whether the server ended the session.
     */
    public function revoke(): bool
    {
        return $this->store->withLock(function (): bool {
            $session = $this->session();

            try {
                return $this->revokeOnServer($session);
            } catch (BlueskyException|RequestException|ConnectionException $exception) {
                report($exception);

                return false;
            } finally {
                $this->store->forget();
            }
        });
    }

    private function revokeOnServer(BlueskySession $session): bool
    {
        $endpoint = $this->resolver->authorizationServer($session->issuer)->revocationEndpoint;

        if ($endpoint === null) {
            return false;
        }

        DpopTransport::post(SigningKey::fromPem($session->key), $endpoint, fn (): array => [
            'token' => $session->refreshToken,
            ...$this->config->authentication($session->issuer),
        ])->throw();

        return true;
    }

    private function session(): BlueskySession
    {
        return $this->store->load() ?? throw new SessionRevokedException('There is no session for this account.');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function send(BlueskySession $session, string $method, array $query, int $timeout): Response
    {
        $this->resolver->assertSafe($session->pds);

        return DpopTransport::get(
            SigningKey::fromPem($session->key),
            "{$session->pds}/xrpc/{$method}",
            $query,
            $session->accessToken,
            $timeout,
        );
    }

    private function tokenWasRejected(Response $response): bool
    {
        return $response->status() === 401 && (
            $response->json('error') === 'invalid_token'
            || str_contains($response->header('WWW-Authenticate'), 'invalid_token')
        );
    }
}
