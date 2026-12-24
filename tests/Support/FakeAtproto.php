<?php

namespace Tests\Support;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;

/**
 * A Bluesky account's servers, strict enough to reject what a real one would: it checks
 * every signature, nonce, one-time code and key binding instead of returning canned replies.
 */
class FakeAtproto
{
    public string $did = 'did:plc:alice';

    public string $handle = 'alice.example';

    public string $pds = 'https://pds.example';

    public string $issuer = 'https://auth.example';

    /** @var array<int, string> */
    public array $alsoKnownAs = ['at://alice.example'];

    /** @var array<int, string> URLs asked for, in order. */
    public array $requested = [];

    /** Replaces the DID the token endpoint says signed in. */
    public ?string $tokenSubject = null;

    public string $grantedScope = 'atproto';

    /** Makes the token endpoint answer with this status and no OAuth error. */
    public ?int $tokenStatus = null;

    /** Makes the account's server answer reads with this status. */
    public ?int $readStatus = null;

    /** @var array<string, array<string, mixed>> Answers to reads, by method. */
    public array $reads = ['app.bsky.feed.getTimeline' => ['feed' => [['post' => ['uri' => 'at://post']]]]];

    /** @var array<int, string> Query strings of successful reads. */
    public array $readQueries = [];

    /** Makes the revocation endpoint answer with this status. */
    public ?int $revocationStatus = null;

    public bool $revoked = false;

    public int $refreshes = 0;

    public ?string $loginHint = null;

    private string $nonce = 'nonce-1';

    /** @var array<int, string> */
    private array $seenJtis = [];

    /** @var array<string, array<string, string>> */
    private array $pushed = [];

    /** @var array<string, array<string, string>> */
    private array $codes = [];

    /** @var array<string, string> Access token to key thumbprint. */
    private array $accessTokens = [];

    /** @var array<string, string> Unused refresh token to key thumbprint. */
    private array $refreshTokens = [];

    /**
     * @param  array{keys: array<int, array<string, string>>}  $clientJwks
     */
    public function __construct(private string $clientId, private array $clientJwks) {}

    public function fake(): static
    {
        Http::fake(fn (Request $request) => $this->respond($request));

        return $this;
    }

    public function rotateNonce(): void
    {
        $this->nonce = Str::random();
    }

    public function expireAccessTokens(): void
    {
        $this->accessTokens = [];
    }

    /**
     * Approve the sign-in behind an authorize URL, as the person would in their browser.
     *
     * @return array{code: string, state: string, iss: string}
     */
    public function approve(string $authorizeUrl): array
    {
        parse_str((string) parse_url($authorizeUrl, PHP_URL_QUERY), $query);

        Assert::assertStringStartsWith("{$this->issuer}/oauth/authorize?", $authorizeUrl);
        Assert::assertEqualsCanonicalizing(['client_id', 'request_uri'], array_keys($query));

        $pushed = $this->pushed[$query['request_uri']];
        $code = Str::random();
        $this->codes[$code] = $pushed;

        return ['code' => $code, 'state' => $pushed['state'], 'iss' => $this->issuer];
    }

    private function respond(Request $request): PromiseInterface
    {
        $this->requested[] = Str::before($request->url(), '?');
        JWT::$timestamp = now()->timestamp;

        if (Str::startsWith($request->url(), "{$this->pds}/xrpc/")) {
            return $this->read($request);
        }

        return match (Str::before($request->url(), '?')) {
            "https://{$this->handle}/.well-known/atproto-did" => Http::response($this->did),
            "https://plc.directory/{$this->did}" => Http::response([
                'id' => $this->did,
                'alsoKnownAs' => $this->alsoKnownAs,
                'service' => [[
                    'id' => '#atproto_pds',
                    'type' => 'AtprotoPersonalDataServer',
                    'serviceEndpoint' => $this->pds,
                ]],
            ]),
            "{$this->pds}/.well-known/oauth-protected-resource" => Http::response([
                'resource' => $this->pds,
                'authorization_servers' => [$this->issuer],
            ]),
            "{$this->issuer}/.well-known/oauth-authorization-server" => Http::response([
                'issuer' => $this->issuer,
                'authorization_endpoint' => "{$this->issuer}/oauth/authorize",
                'token_endpoint' => "{$this->issuer}/oauth/token",
                'pushed_authorization_request_endpoint' => "{$this->issuer}/oauth/par",
                'revocation_endpoint' => "{$this->issuer}/oauth/revoke",
            ]),
            "{$this->issuer}/oauth/par" => $this->signed($request, $this->par(...)),
            "{$this->issuer}/oauth/token" => $this->signed($request, $this->token(...)),
            "{$this->issuer}/oauth/revoke" => $this->signed($request, $this->revoke(...)),
            default => Http::response([], 404),
        };
    }

    /**
     * @param  callable(array<string, string>, string): PromiseInterface  $then
     */
    private function signed(Request $request, callable $then): PromiseInterface
    {
        [$thumbprint, $nonce] = $this->checkProof($request);

        if ($nonce !== $this->nonce) {
            return $this->reply(['error' => 'use_dpop_nonce'], 400);
        }

        parse_str($request->body(), $body);
        $this->checkClientAssertion($body);

        return $then($body, $thumbprint);
    }

    /**
     * @param  array<string, string>  $body
     */
    private function par(array $body, string $thumbprint): PromiseInterface
    {
        Assert::assertSame('code', $body['response_type']);
        Assert::assertSame('S256', $body['code_challenge_method']);
        Assert::assertContains('atproto', explode(' ', $body['scope']));
        Assert::assertNotEmpty($body['state']);

        $this->loginHint = $body['login_hint'] ?? null;
        $uri = 'urn:ietf:params:oauth:request_uri:'.Str::random();
        $this->pushed[$uri] = [...$body, 'jkt' => $thumbprint];

        return $this->reply(['request_uri' => $uri, 'expires_in' => 60], 201);
    }

    /**
     * @param  array<string, string>  $body
     */
    private function token(array $body, string $thumbprint): PromiseInterface
    {
        if ($this->tokenStatus !== null) {
            return $this->reply([], $this->tokenStatus);
        }

        if ($body['grant_type'] === 'refresh_token') {
            $boundTo = $this->refreshTokens[$body['refresh_token']] ?? null;
            unset($this->refreshTokens[$body['refresh_token']]);
            $this->refreshes++;

            return $boundTo === $thumbprint && ! $this->revoked
                ? $this->issueTokens($thumbprint)
                : $this->reply(['error' => 'invalid_grant'], 400);
        }

        $pushed = $this->codes[$body['code']] ?? null;
        unset($this->codes[$body['code']]);

        $challenge = JWT::urlsafeB64Encode(hash('sha256', $body['code_verifier'], true));
        $valid = $pushed !== null
            && $pushed['jkt'] === $thumbprint
            && $pushed['code_challenge'] === $challenge
            && $pushed['redirect_uri'] === $body['redirect_uri'];

        return $valid ? $this->issueTokens($thumbprint) : $this->reply(['error' => 'invalid_grant'], 400);
    }

    /**
     * @param  array<string, string>  $body
     */
    private function revoke(array $body): PromiseInterface
    {
        if ($this->revocationStatus !== null) {
            return $this->reply([], $this->revocationStatus);
        }

        $this->revoked = isset($this->refreshTokens[$body['token']]);

        return $this->reply([]);
    }

    private function read(Request $request): PromiseInterface
    {
        [$thumbprint, $nonce, $ath] = $this->checkProof($request);

        if ($nonce !== $this->nonce) {
            return $this->reply(['error' => 'use_dpop_nonce'], 401, [
                'WWW-Authenticate' => 'DPoP error="use_dpop_nonce"',
            ]);
        }

        $token = Str::after($request->header('Authorization')[0], 'DPoP ');

        if (($this->accessTokens[$token] ?? null) !== $thumbprint) {
            return $this->reply(['error' => 'invalid_token'], 401, [
                'WWW-Authenticate' => 'DPoP error="invalid_token"',
            ]);
        }

        Assert::assertSame(JWT::urlsafeB64Encode(hash('sha256', $token, true)), $ath);

        $method = Str::before(Str::after($request->url(), '/xrpc/'), '?');

        if ($this->readStatus !== null || ! isset($this->reads[$method])) {
            return $this->reply([], $this->readStatus ?? 404);
        }

        $this->readQueries[] = Str::after($request->url(), '?');

        return $this->reply($this->reads[$method]);
    }

    private function issueTokens(string $thumbprint): PromiseInterface
    {
        $access = 'access-'.Str::random();
        $refresh = 'refresh-'.Str::random();
        $this->accessTokens[$access] = $thumbprint;
        $this->refreshTokens[$refresh] = $thumbprint;

        return $this->reply([
            'access_token' => $access,
            'refresh_token' => $refresh,
            'token_type' => 'DPoP',
            'expires_in' => 900,
            'scope' => $this->grantedScope,
            'sub' => $this->tokenSubject ?? $this->did,
        ]);
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string} The key's thumbprint, the nonce and the token hash.
     */
    private function checkProof(Request $request): array
    {
        $proof = $request->header('DPoP')[0];
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $proof)[0]), true);

        Assert::assertSame('dpop+jwt', $header['typ']);
        Assert::assertArrayNotHasKey('d', $header['jwk'], 'The proof contains the private key.');

        $claims = JWT::decode($proof, JWK::parseKey($header['jwk'], 'ES256'));

        Assert::assertSame($request->method(), $claims->htm);
        Assert::assertSame(Str::before($request->url(), '?'), $claims->htu);
        $this->assertFresh($claims->jti);

        $thumbprint = hash('sha256', json_encode([
            'crv' => $header['jwk']['crv'],
            'kty' => $header['jwk']['kty'],
            'x' => $header['jwk']['x'],
            'y' => $header['jwk']['y'],
        ]));

        return [$thumbprint, $claims->nonce ?? null, $claims->ath ?? null];
    }

    /**
     * @param  array<string, string>  $body
     */
    private function checkClientAssertion(array $body): void
    {
        Assert::assertSame($this->clientId, $body['client_id']);
        Assert::assertSame('urn:ietf:params:oauth:client-assertion-type:jwt-bearer', $body['client_assertion_type']);

        $claims = JWT::decode($body['client_assertion'], JWK::parseKeySet($this->clientJwks));

        Assert::assertSame($this->clientId, $claims->iss);
        Assert::assertSame($this->clientId, $claims->sub);
        Assert::assertSame($this->issuer, $claims->aud);
        $this->assertFresh($claims->jti);
    }

    private function assertFresh(string $jti): void
    {
        Assert::assertNotContains($jti, $this->seenJtis, 'A signed token was used twice.');
        $this->seenJtis[] = $jti;
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function reply(array $body, int $status = 200, array $headers = []): PromiseInterface
    {
        return Http::response($body, $status, ['DPoP-Nonce' => $this->nonce, ...$headers]);
    }
}
