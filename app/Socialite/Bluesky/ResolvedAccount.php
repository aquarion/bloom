<?php

namespace App\Socialite\Bluesky;

final readonly class ResolvedAccount
{
    public function __construct(
        public string $did,
        public string $handle,
        public string $pds,
        public AuthorizationServer $server,
    ) {}
}
