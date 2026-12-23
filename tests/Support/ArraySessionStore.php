<?php

namespace Tests\Support;

use App\Socialite\Bluesky\BlueskySession;
use App\Socialite\Bluesky\SessionStore;
use Closure;

class ArraySessionStore implements SessionStore
{
    /** Runs once, just before the lock is granted, to stand in for another request. */
    public ?Closure $beforeLock = null;

    public function __construct(public ?BlueskySession $session = null) {}

    public function load(): ?BlueskySession
    {
        return $this->session;
    }

    public function save(BlueskySession $session): void
    {
        $this->session = $session;
    }

    public function forget(): void
    {
        $this->session = null;
    }

    public function withLock(Closure $callback): mixed
    {
        $before = $this->beforeLock;
        $this->beforeLock = null;

        if ($before) {
            $before();
        }

        return $callback();
    }
}
