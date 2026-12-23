<?php

use App\Services\Mastodon\MastodonOAuthService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\InvalidStateException;

// Socialite reads its state and PKCE verifier from the request's session.
beforeEach(fn () => request()->setLaravelSession(session()->driver()));

/**
 * Fake a Mastodon server's app registration and its OAuth server metadata, then return
 * the query parameters of the authorize URL Bloom builds for it.
 *
 * @return array<string, string>
 */
function mastodonAuthorizeQuery(mixed $metadata): array
{
    Http::fake([
        'mastodon.example/api/v1/apps' => Http::response([
            'client_id' => 'fake-client-id',
            'client_secret' => 'fake-client-secret',
        ]),
        'mastodon.example/.well-known/oauth-authorization-server' => $metadata,
    ]);

    $url = (new MastodonOAuthService)
        ->getAuthorizeUrl('https://mastodon.example', 'https://bloom.test/auth/mastodon/callback');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

/**
 * Return from the server to Bloom with the given code, and finish signing in.
 *
 * @param  array<string, string>  $session
 * @return array{access_token: string, handle: string}
 */
function completeMastodonSignIn(string $code = 'auth-code', array $session = []): array
{
    session([
        'state' => 'the-state',
        'mastodon_client_id_https://mastodon.example' => 'fake-client-id',
        'mastodon_client_secret_https://mastodon.example' => 'fake-client-secret',
        ...$session,
    ]);
    request()->merge(['code' => $code, 'state' => 'the-state']);

    return (new MastodonOAuthService)
        ->completeSignIn('https://mastodon.example', 'https://bloom.test/auth/mastodon/callback');
}

it('registers a dynamic client and returns an authorize url', function () {
    Http::fake([
        'mastodon.example/api/v1/apps' => Http::response([
            'client_id' => 'fake-client-id',
            'client_secret' => 'fake-client-secret',
        ]),
        'mastodon.example/.well-known/oauth-authorization-server' => Http::response([], 404),
    ]);

    $service = new MastodonOAuthService;
    $url = $service->getAuthorizeUrl('https://mastodon.example', 'https://bloom.test/auth/mastodon/callback');

    expect($url)->toContain('mastodon.example/oauth/authorize')
        ->and($url)->toContain('fake-client-id')
        ->and($url)->toContain('code');
});

it('exchanges a code for an access token', function () {
    Http::fake([
        'mastodon.example/oauth/token' => Http::response([
            'access_token' => 'user-token-abc',
        ]),
        'mastodon.example/api/v1/accounts/verify_credentials' => Http::response([
            'acct' => 'testuser',
        ]),
    ]);

    $result = completeMastodonSignIn();

    expect($result['access_token'])->toBe('user-token-abc')
        ->and($result['handle'])->toBe('@testuser@mastodon.example');
});

it('sends only the standard authorization parameters to servers without PKCE', function () {
    session(['code_verifier' => 'left-over-from-an-earlier-attempt']);

    $query = mastodonAuthorizeQuery(Http::response([], 404));

    expect($query)->toEqual([
        'state' => session('state'),
        'scope' => 'read:statuses read:accounts read:follows',
        'response_type' => 'code',
        'redirect_uri' => 'https://bloom.test/auth/mastodon/callback',
        'client_id' => 'fake-client-id',
    ])
        ->and($query['state'])->not->toBeEmpty()
        ->and(session('code_verifier'))->toBeNull();
});

it('sends a PKCE challenge matching the stored verifier when the server supports S256', function () {
    $query = mastodonAuthorizeQuery(Http::response(['code_challenge_methods_supported' => ['S256']]));

    $verifier = session('code_verifier');
    $expected = rtrim(strtr(base64_encode(hash('sha256', (string) $verifier, true)), '+/', '-_'), '=');

    expect($verifier)->toBeString()
        ->and(strlen($verifier))->toBeGreaterThanOrEqual(43)
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['code_challenge'])->toBe($expected);
});

it('connects without PKCE when the server metadata cannot be used', function (Closure $metadata) {
    $query = mastodonAuthorizeQuery($metadata());

    expect($query)->toHaveKey('client_id', 'fake-client-id')
        ->and($query)->not->toHaveKey('code_challenge');
})->with([
    'unreachable' => fn () => Http::failedConnection(),
    'not JSON' => fn () => Http::response('<html></html>'),
    'no S256' => fn () => Http::response(['code_challenge_methods_supported' => ['plain']]),
    'malformed methods' => fn () => Http::response(['code_challenge_methods_supported' => 'S256']),
]);

it('sends the PKCE verifier when exchanging the code', function (?string $verifier) {
    Http::fake([
        'mastodon.example/oauth/token' => Http::response(['access_token' => 'user-token-abc']),
        'mastodon.example/api/v1/accounts/verify_credentials' => Http::response(['acct' => 'testuser']),
    ]);

    completeMastodonSignIn(session: ['code_verifier' => $verifier]);

    Http::assertSent(function (Request $request) use ($verifier) {
        if ($request->url() !== 'https://mastodon.example/oauth/token') {
            return false;
        }

        parse_str($request->body(), $body);

        return $request->method() === 'POST'
            && $body['grant_type'] === 'authorization_code'
            && $body['code'] === 'auth-code'
            && $body['client_id'] === 'fake-client-id'
            && $body['client_secret'] === 'fake-client-secret'
            && $body['redirect_uri'] === 'https://bloom.test/auth/mastodon/callback'
            && $body['scope'] === 'read:statuses read:accounts read:follows'
            && ($body['code_verifier'] ?? null) === $verifier;
    });
})->with(['with a verifier' => 'the-verifier', 'without a verifier' => null]);

it('does not look up the account when the server refuses the code', function () {
    Http::fake([
        'mastodon.example/oauth/token' => Http::response(['error' => 'invalid_grant'], 400),
        'mastodon.example/api/v1/accounts/verify_credentials' => Http::response(['acct' => 'testuser']),
    ]);

    expect(fn () => completeMastodonSignIn('expired-code'))->toThrow(RequestException::class);

    Http::assertSentCount(1);
});

it('does not follow a redirect from the token endpoint', function () {
    Http::fake([
        'mastodon.example/oauth/token' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        '*' => Http::response(['access_token' => 'from-the-redirect', 'acct' => 'testuser']),
    ]);

    expect(fn () => completeMastodonSignIn())->toThrow(UnexpectedValueException::class);

    Http::assertSentCount(1);
});

it('refuses to finish signing in when the state does not match', function () {
    Http::fake();

    expect(fn () => completeMastodonSignIn(session: ['state' => 'something-else']))
        ->toThrow(InvalidStateException::class);

    Http::assertNothingSent();
});
