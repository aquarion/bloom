<?php

namespace App\Socialite\Bluesky;

use Closure;

/**
 * Where the app keeps one connected account's session. The session holds a private key and
 * tokens, so it should be encrypted at rest.
 */
interface SessionStore
{
    /**
     * Must return what was last saved, even if another process saved it.
     */
    public function load(): ?BlueskySession;

    public function save(BlueskySession $session): void;

    public function forget(): void;

    /**
     * Run the callback while no other process holds this account's lock. Refresh tokens
     * only work once, so two refreshes at the same time could end the session.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withLock(Closure $callback): mixed;
}
