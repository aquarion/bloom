<?php

namespace App\Socialite\Bluesky;

use Firebase\JWT\JWT;
use InvalidArgumentException;
use RuntimeException;

/**
 * A P-256 private key that signs ES256 tokens.
 */
final readonly class SigningKey
{
    /**
     * @param  array{crv: string, kty: string, x: string, y: string}  $publicJwk
     */
    private function __construct(private string $pem, private array $publicJwk) {}

    public static function generate(): self
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if ($key === false || ! openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Could not generate a signing key.');
        }

        return self::fromPem($pem);
    }

    public static function fromPem(#[\SensitiveParameter] string $pem): self
    {
        $key = openssl_pkey_get_private($pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($details === false || ($details['ec']['curve_name'] ?? null) !== 'prime256v1') {
            throw new InvalidArgumentException('The signing key is not a P-256 private key.');
        }

        // OpenSSL drops leading zero bytes, but a JWK coordinate is always 32 bytes.
        $coordinate = fn (string $bytes): string => JWT::urlsafeB64Encode(str_pad($bytes, 32, "\0", STR_PAD_LEFT));

        return new self($pem, [
            'crv' => 'P-256',
            'kty' => 'EC',
            'x' => $coordinate($details['ec']['x']),
            'y' => $coordinate($details['ec']['y']),
        ]);
    }

    public function toPem(): string
    {
        return $this->pem;
    }

    /**
     * @return array{crv: string, kty: string, x: string, y: string}
     */
    public function publicJwk(): array
    {
        return $this->publicJwk;
    }

    /**
     * The RFC 7638 thumbprint, which identifies the key without revealing it.
     */
    public function thumbprint(): string
    {
        return JWT::urlsafeB64Encode(hash('sha256', json_encode($this->publicJwk, JSON_THROW_ON_ERROR), true));
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $header
     */
    public function sign(array $claims, array $header = []): string
    {
        return JWT::encode($claims, $this->pem, 'ES256', head: $header);
    }
}
