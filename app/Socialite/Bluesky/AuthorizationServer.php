<?php

namespace App\Socialite\Bluesky;

/**
 * The parts of an authorization server's metadata that sign-in needs.
 */
final readonly class AuthorizationServer
{
    public function __construct(
        public string $issuer,
        public string $authorizationEndpoint,
        public string $tokenEndpoint,
        public string $pushedAuthorizationEndpoint,
        public ?string $revocationEndpoint,
    ) {}
}
