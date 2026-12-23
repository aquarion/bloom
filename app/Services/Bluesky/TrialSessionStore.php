<?php

namespace App\Services\Bluesky;

use App\Socialite\Bluesky\BlueskySession;
use App\Socialite\Bluesky\SessionStore;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Trial only (#538): keeps one Bloom user's Bluesky session in the cache, encrypted. #542
 * replaces it with the social_accounts table.
 */
class TrialSessionStore implements SessionStore
{
    private const DAYS = 14;

    public function __construct(private int $userId, private string $did) {}

    /**
     * @return array<int, string>
     */
    public static function didsFor(int $userId): array
    {
        return Cache::get("bluesky-trial:{$userId}:dids", []);
    }

    public function load(): ?BlueskySession
    {
        $stored = Cache::get($this->key());

        return $stored === null ? null : BlueskySession::fromArray(decrypt($stored));
    }

    public function save(BlueskySession $session): void
    {
        Cache::put($this->key(), encrypt($session->toArray()), now()->addDays(self::DAYS));
        $this->putDids([...self::didsFor($this->userId), $this->did]);
    }

    public function forget(): void
    {
        Cache::forget($this->key());
        $this->putDids(array_diff(self::didsFor($this->userId), [$this->did]));
    }

    public function withLock(Closure $callback): mixed
    {
        return Cache::lock($this->key().':lock', 60)->block(20, $callback);
    }

    /**
     * @param  array<int, string>  $dids
     */
    private function putDids(array $dids): void
    {
        Cache::put("bluesky-trial:{$this->userId}:dids", array_values(array_unique($dids)), now()->addDays(self::DAYS));
    }

    private function key(): string
    {
        return "bluesky-trial:{$this->userId}:{$this->did}";
    }
}
