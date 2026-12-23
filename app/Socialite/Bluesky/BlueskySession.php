<?php

namespace App\Socialite\Bluesky;

/**
 * Everything needed to act for one connected account. The key belongs to this session alone,
 * and its tokens don't work without it.
 */
final readonly class BlueskySession
{
    public function __construct(
        public string $did,
        public string $handle,
        public string $pds,
        public string $issuer,
        public string $scope,
        #[\SensitiveParameter] public string $accessToken,
        #[\SensitiveParameter] public string $refreshToken,
        public int $expiresAt,
        #[\SensitiveParameter] public string $key,
    ) {}

    /**
     * @param  array<string, mixed>  $response  A token response that has already been checked.
     */
    public function withTokens(#[\SensitiveParameter] array $response): self
    {
        return new self(
            $this->did,
            $this->handle,
            $this->pds,
            $this->issuer,
            $response['scope'],
            $response['access_token'],
            $response['refresh_token'],
            now()->timestamp + (int) ($response['expires_in'] ?? 300),
            $this->key,
        );
    }

    public function expiresWithin(int $seconds): bool
    {
        return $this->expiresAt - now()->timestamp <= $seconds;
    }

    /**
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array<string, string|int>  $session
     */
    public static function fromArray(#[\SensitiveParameter] array $session): self
    {
        return new self(...$session);
    }
}
