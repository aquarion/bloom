<?php

namespace App\Models;

use App\Concerns\HasJsonPreferences;
use App\Enums\ProviderType;
use App\Services\Bluesky\ServerCheck;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * @property array<string, string|int>|null $oauth_session A BlueskySession, for accounts connected with OAuth.
 * @property-read string|null $feed_name Virtual attribute (see feedName()) — not a DB column.
 */
class SocialAccount extends Model
{
    use HasFactory, HasJsonPreferences;

    protected $fillable = [
        'user_id', 'provider', 'feed_type', 'instance_url',
        'access_token', 'token_secret', 'oauth_session', 'handle', 'did',
        'auth_failed_at', 'feed_settings',
    ];

    protected $hidden = ['access_token', 'token_secret', 'oauth_session'];

    protected $appends = ['feed_name'];

    protected $casts = [
        'provider' => ProviderType::class,
        'access_token' => 'encrypted',  // pragma: allowlist secret
        'token_secret' => 'encrypted',  // pragma: allowlist secret
        'oauth_session' => 'encrypted:array',
        'auth_failed_at' => 'datetime',
        'feed_settings' => 'array',
    ];

    protected string $preferencesColumn = 'feed_settings';

    protected array $preferencesDefaults = [
        'max_posts' => 20,
        'max_age_days' => null,
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Public-facing name for a non-home feed — the instance host for a public
     * Mastodon timeline, or (for a Bluesky algorithmic feed) the real display
     * name Bluesky's API returned when the feed was connected, falling back to
     * a humanized slug from the feed URI for feeds connected before that
     * resolution existed. Null for home accounts, which show their own handle
     * instead. Shared by the feed's SourceBadge (#219) and the connections
     * settings page, so both surfaces agree on a feed's display name.
     */
    protected function feedName(): Attribute
    {
        return Attribute::make(
            get: fn () => match ($this->feed_type) {
                'public_mastodon' => parse_url($this->instance_url ?? '', PHP_URL_HOST) ?: $this->instance_url,
                'bluesky_feed' => $this->getPreference('feed_name')
                    ?: $this->humanizeFeedSlug((string) $this->getPreference('feed_uri', '')),
                default => null,
            },
        );
    }

    private function humanizeFeedSlug(string $feedUri): ?string
    {
        $slug = basename($feedUri);

        if ($slug === '' || $slug === '.') {
            return null;
        }

        return ucwords(str_replace(['-', '_'], ' ', $slug));
    }

    /**
     * Whether a Bluesky account was connected with OAuth instead of an app password. Stays true
     * after the sign-in ends, so that Bloom knows how to reconnect it.
     */
    public function usesBlueskyOAuth(): bool
    {
        return $this->provider === ProviderType::Bluesky && $this->did !== null;
    }

    /**
     * Whether a Bluesky account is kept on Bluesky's own servers, rather than on another atproto
     * server such as Blacksky's. The handle can't tell, because people can use their own domain.
     */
    public function isHostedByBluesky(): bool
    {
        if ($this->provider !== ProviderType::Bluesky) {
            return false;
        }

        $host = strtolower((string) parse_url($this->instance_url ?? ServerCheck::DEFAULT_SERVER, PHP_URL_HOST));

        return $host === 'bsky.social' || str_ends_with($host, '.bsky.network');
    }

    /**
     * The account's permanent ID. App password accounts don't have it stored, but their server
     * put it in the token it issued.
     */
    public function blueskyDid(): ?string
    {
        return $this->did ?? self::didFromToken($this->access_token);
    }

    /**
     * Only for tokens Bloom got from the account's server, because the signature isn't checked.
     */
    public static function didFromToken(#[\SensitiveParameter] ?string $token): ?string
    {
        $payload = explode('.', (string) $token)[1] ?? '';
        $did = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true)['sub'] ?? null;

        return is_string($did) && str_starts_with($did, 'did:') ? $did : null;
    }

    /**
     * Find $user's connection to a Bluesky account. The handle only counts for connections with
     * no known DID, such as ones restored without their tokens, because handles can change hands.
     */
    public static function findBluesky(User $user, string $did, string $handle): ?self
    {
        $accounts = $user->socialAccounts()
            ->where('provider', ProviderType::Bluesky)
            ->where('feed_type', 'home')
            ->orderBy('id')
            ->get();

        return $accounts->firstWhere('did', $did)
            ?? $accounts->first(fn (self $account): bool => $account->blueskyDid() === $did)
            ?? $accounts->first(fn (self $account): bool => $account->blueskyDid() === null
                && strcasecmp((string) $account->handle, $handle) === 0);
    }

    /** @return array{provider: string, feed_type: string, instance_url: ?string, handle: ?string} */
    public function toArchive(): array
    {
        return [
            'provider' => $this->provider->value,
            'feed_type' => $this->feed_type,
            'instance_url' => $this->instance_url,
            'handle' => $this->handle,
        ];
    }

    /**
     * Build fillable attributes for a fresh SocialAccount::create() call from an
     * archived Tombstone entry. Never restores a token — resurrected accounts
     * always reauth, per the tombstones design. Switches on the owning
     * Tombstone's schema_version so a shape this code doesn't recognise fails
     * loudly instead of being silently misread.
     *
     * @param  array<string, mixed>  $archived
     * @return array<string, mixed>
     */
    public static function rehydrate(array $archived, int $schemaVersion): array
    {
        if ($schemaVersion !== Tombstone::CURRENT_SCHEMA_VERSION) {
            throw new RuntimeException("Unrecognised social-account archive schema version: {$schemaVersion}");
        }

        return [
            'provider' => $archived['provider'],
            'feed_type' => $archived['feed_type'],
            'instance_url' => $archived['instance_url'],
            'handle' => $archived['handle'],
            'auth_failed_at' => now(),
        ];
    }

    /**
     * Whether $user already has a social account matching the given provider and
     * (optionally) feed type, instance URL, and handle — the "already connected"
     * check duplicated across the connect flows before this helper existed.
     */
    public static function existsFor(
        User $user,
        ProviderType $provider,
        ?string $instanceUrl = null,
        ?string $handle = null,
        ?string $feedType = null,
    ): bool {
        return $user->socialAccounts()
            ->where('provider', $provider)
            ->when($feedType !== null, fn ($query) => $query->where('feed_type', $feedType))
            ->when($instanceUrl !== null, fn ($query) => $query->where('instance_url', $instanceUrl))
            ->when($handle !== null, fn ($query) => $query->where('handle', $handle))
            ->exists();
    }

    /**
     * The connected account that reads this algorithmic feed: the one that found it when it was
     * added, because other servers might not know it. Otherwise, the oldest.
     *
     * @param  Collection<int, self>  $accounts  The same person's accounts.
     */
    public function feedReader(Collection $accounts): ?self
    {
        $homeAccounts = $accounts
            ->where('provider', ProviderType::Bluesky)
            ->where('feed_type', 'home')
            ->sortBy('id');

        return $homeAccounts->firstWhere('id', $this->getPreference('reader_id')) ?? $homeAccounts->first();
    }

    /**
     * Whether $user already has a Bluesky algorithmic feed connected for the given feed URI.
     */
    public static function existsWithFeedUri(User $user, string $feedUri): bool
    {
        return $user->socialAccounts()
            ->where('provider', ProviderType::Bluesky)
            ->where('feed_type', 'bluesky_feed')
            ->whereJsonContains('feed_settings->feed_uri', $feedUri)
            ->exists();
    }
}
