<?php

namespace App\Services\Bluesky;

use App\Models\SocialAccount;
use App\Socialite\Bluesky\BlueskySession;
use App\Socialite\Bluesky\SessionStore;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps a connected account's Bluesky sign-in on its social_accounts row, encrypted.
 */
class AccountSessionStore implements SessionStore
{
    /** Longer than a refresh can take, so the lock can't run out halfway through one. */
    private const LOCK_SECONDS = 90;

    private const WAIT_SECONDS = 10;

    public function __construct(private SocialAccount $account) {}

    public function load(): ?BlueskySession
    {
        // Read again each time, because another request may have refreshed the tokens.
        $session = SocialAccount::query()->find($this->account->id)?->oauth_session;

        return $session === null ? null : BlueskySession::fromArray($session);
    }

    public function save(BlueskySession $session): void
    {
        $this->account->refresh()->update(['oauth_session' => $session->toArray()]);
    }

    public function forget(): void
    {
        $this->account->refresh()->update(['oauth_session' => null]);
    }

    public function withLock(Closure $callback, int $wait = self::WAIT_SECONDS): mixed
    {
        try {
            return Cache::lock("bluesky-session:{$this->account->id}", self::LOCK_SECONDS)->block($wait, $callback);
        } catch (LockTimeoutException $exception) {
            throw new ConnectionException('Another request is still refreshing this account.', previous: $exception);
        }
    }
}
