<?php

namespace App\Socialite\Bluesky;

use Illuminate\Support\Str;

/**
 * How the app identifies itself. There is no registration step: the app publishes
 * metadata() at the client ID's URL and jwks() at the JWKS URL, and servers fetch them.
 */
final readonly class ClientConfig
{
    /**
     * @param  SigningKey  $key  Proves requests come from the app. Servers end every session
     *                           that used it if it stops being published.
     * @param  array<int, string>  $scopes  Must include "atproto".
     */
    public function __construct(
        public string $clientId,
        public string $jwksUrl,
        public string $redirectUrl,
        public SigningKey $key,
        public array $scopes,
        public string $name,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return [
            'client_id' => $this->clientId,
            'client_name' => $this->name,
            'application_type' => 'web',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'redirect_uris' => [$this->redirectUrl],
            'scope' => $this->scope(),
            'token_endpoint_auth_method' => 'private_key_jwt',
            'token_endpoint_auth_signing_alg' => 'ES256',
            'dpop_bound_access_tokens' => true,
            'jwks_uri' => $this->jwksUrl,
        ];
    }

    /**
     * @return array{keys: array<int, array<string, string>>}
     */
    public function jwks(): array
    {
        return ['keys' => [[
            ...$this->key->publicJwk(),
            'alg' => 'ES256',
            'use' => 'sig',
            'kid' => $this->key->thumbprint(),
        ]]];
    }

    public function scope(): string
    {
        return implode(' ', $this->scopes);
    }

    /**
     * The fields that prove a request to an authorization server comes from the app. Each
     * one can only be used once.
     *
     * @return array<string, string>
     */
    public function authentication(string $issuer): array
    {
        return [
            'client_id' => $this->clientId,
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $this->key->sign([
                'iss' => $this->clientId,
                'sub' => $this->clientId,
                'aud' => $issuer,
                'jti' => Str::random(40),
                'iat' => now()->timestamp,
                'exp' => now()->addMinute()->timestamp,
            ], ['kid' => $this->key->thumbprint()]),
        ];
    }
}
