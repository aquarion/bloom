<?php

namespace App\Services\Bluesky;

use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskyClient;
use App\Socialite\Bluesky\BlueskyProvider;
use App\Socialite\Bluesky\ClientConfig;
use App\Socialite\Bluesky\SessionStore;
use App\Socialite\Bluesky\SigningKey;
use RuntimeException;

/**
 * Sets up the Bluesky driver with Bloom's key, addresses and permissions.
 */
class BlueskyOAuth
{
    /**
     * The read calls Bloom makes. Asking for anything else means everyone has to approve again.
     */
    private const READS = [
        'app.bsky.actor.getProfiles',
        'app.bsky.feed.getFeed',
        'app.bsky.feed.getFeedGenerator',
        // Bloom doesn't call this, but an account's server does while answering getFeed.
        'app.bsky.feed.getFeedSkeleton',
        'app.bsky.feed.getPostThread',
        'app.bsky.feed.getTimeline',
        'app.bsky.unspecced.getPopularFeedGenerators',
    ];

    public function __construct(private AccountResolver $resolver) {}

    /**
     * Each copy of Bloom needs its own key, so one without a key can only use app passwords.
     */
    public function isConfigured(): bool
    {
        return filled(config('services.bluesky.oauth_private_key'));
    }

    public function config(): ClientConfig
    {
        $key = base64_decode((string) config('services.bluesky.oauth_private_key'), true);

        if (! $key) {
            throw new RuntimeException('BLUESKY_OAUTH_PRIVATE_KEY is not set. Create one with: php artisan bluesky:oauth-key');
        }

        return new ClientConfig(
            clientId: route('bluesky.oauth.metadata'),
            jwksUrl: route('bluesky.oauth.jwks'),
            redirectUrl: route('bluesky.oauth.callback'),
            key: SigningKey::fromPem($key),
            scopes: ['atproto', ...array_map(fn (string $method): string => "rpc:{$method}?aud=*", self::READS)],
            name: 'Bloom',
        );
    }

    public function provider(): BlueskyProvider
    {
        return new BlueskyProvider(request(), $this->config(), $this->resolver);
    }

    public function client(SessionStore $store): BlueskyClient
    {
        return new BlueskyClient($this->config(), $this->resolver, $store);
    }
}
