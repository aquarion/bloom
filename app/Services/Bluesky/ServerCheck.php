<?php

namespace App\Services\Bluesky;

use App\Rules\SafeInstanceUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * Checks a Bluesky server's address before Bloom contacts it. An address that was safe when
 * the account was connected may not be now, because its DNS can change.
 */
class ServerCheck
{
    public const DEFAULT_SERVER = 'https://bsky.social';

    private const TTL = 60; // 1 minute

    /**
     * A good result is kept briefly, because a page of posts takes several requests and a slow
     * DNS lookup isn't covered by their timeouts.
     *
     * @throws ConnectionException
     */
    public function assertSafe(string $server): void
    {
        $cacheKey = 'bluesky:safe-server:'.md5($server);

        if ($server === self::DEFAULT_SERVER || Cache::has($cacheKey)) {
            return;
        }

        $validator = Validator::make(['server' => $server], ['server' => [new SafeInstanceUrl]]);

        if ($validator->fails()) {
            throw new ConnectionException("Can't use this account's server: {$validator->errors()->first()}");
        }

        Cache::put($cacheKey, true, self::TTL);
    }
}
