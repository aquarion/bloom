<?php

namespace App\Services\Bluesky;

use Illuminate\Support\Facades\Http;

class BlueskyAuthService
{
    private const DEFAULT_PDS = 'https://bsky.social';

    private const TIMEOUT = 10;

    public function createSession(string $identifier, #[\SensitiveParameter] string $appPassword, string $pdsUrl = self::DEFAULT_PDS): array
    {
        $response = Http::timeout(self::TIMEOUT)->post(rtrim($pdsUrl, '/').'/xrpc/com.atproto.server.createSession', [
            'identifier' => $identifier,
            'password' => $appPassword,
        ])->throw()->json();

        return [
            'access_token' => $response['accessJwt'],
            'refresh_token' => $response['refreshJwt'],
            'handle' => '@'.$response['handle'],
        ];
    }

    public function refreshSession(string $refreshToken, string $pdsUrl = self::DEFAULT_PDS): array
    {
        $response = Http::timeout(self::TIMEOUT)->withToken($refreshToken)
            ->send('POST', rtrim($pdsUrl, '/').'/xrpc/com.atproto.server.refreshSession')
            ->throw()
            ->json();

        return [
            'access_token' => $response['accessJwt'],
            'refresh_token' => $response['refreshJwt'],
        ];
    }
}
