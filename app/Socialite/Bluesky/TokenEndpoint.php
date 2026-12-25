<?php

namespace App\Socialite\Bluesky;

use Illuminate\Http\Client\Response;

/**
 * Exchanges a code or refresh token, and checks that the answer is for the right account.
 */
final readonly class TokenEndpoint
{
    public function __construct(private ClientConfig $config) {}

    /**
     * @param  array<string, string>  $grant
     * @return array<string, mixed>
     */
    public function request(
        string $url,
        string $issuer,
        SigningKey $key,
        string $expectedDid,
        #[\SensitiveParameter] array $grant,
    ): array {
        $response = DpopTransport::post($key, $url, fn (): array => [
            ...$grant,
            ...$this->config->authentication($issuer),
        ]);

        $this->rejectErrors($response);
        $tokens = $response->json();

        foreach (['access_token', 'refresh_token', 'scope', 'sub'] as $field) {
            if (! is_string($tokens[$field] ?? null) || $tokens[$field] === '') {
                throw new BlueskyException("The authorization server's answer has no {$field}.");
            }
        }

        if ($tokens['sub'] !== $expectedDid) {
            throw new BlueskyException('A different account signed in.');
        }

        if (strcasecmp($tokens['token_type'] ?? '', 'DPoP') !== 0
            || ! in_array('atproto', explode(' ', $tokens['scope']), true)) {
            throw new BlueskyException('The authorization server did not grant the access that was asked for.');
        }

        return $tokens;
    }

    private function rejectErrors(Response $response): void
    {
        if ($response->json('error') === 'invalid_grant') {
            throw new SessionRevokedException('The authorization server no longer accepts this sign-in.');
        }

        // Anything else could be temporary, so it stays an HTTP error for the app to retry.
        $response->throw();
    }
}
