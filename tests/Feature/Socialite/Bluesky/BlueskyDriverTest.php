<?php

use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskyClient;
use App\Socialite\Bluesky\BlueskyException;
use App\Socialite\Bluesky\BlueskyProvider;
use App\Socialite\Bluesky\BlueskySession;
use App\Socialite\Bluesky\ClientConfig;
use App\Socialite\Bluesky\SessionRevokedException;
use App\Socialite\Bluesky\SigningKey;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Socialite\Two\InvalidStateException;
use Tests\Support\ArraySessionStore;
use Tests\Support\FakeAtproto;

beforeEach(function () {
    $this->config = new ClientConfig(
        clientId: 'https://bloom.test/oauth/bluesky/client-metadata.json',
        jwksUrl: 'https://bloom.test/oauth/bluesky/jwks.json',
        redirectUrl: 'https://bloom.test/callback',
        key: SigningKey::generate(),
        scopes: ['atproto'],
        name: 'Bloom',
    );
    $this->server = (new FakeAtproto($this->config->clientId, $this->config->jwks()))->fake();
    $this->checkedUrls = [];
    $this->resolver = new AccountResolver(
        assertSafeUrl: function (string $url): void {
            $this->checkedUrls[] = $url;
        },
        lookupTxt: fn (string $name): array => [],
    );

    request()->setLaravelSession(session()->driver());

    $this->provider = fn () => new BlueskyProvider(request(), $this->config, $this->resolver);
    $this->signIn = function (?string $account = null): BlueskySession {
        $url = ($this->provider)()->forAccount($account ?? $this->server->handle)->redirect()->getTargetUrl();
        request()->merge($this->server->approve($url));

        return ($this->provider)()->user()->session;
    };
});

it('signs in with a handle', function () {
    $url = ($this->provider)()->forAccount('@Alice.example')->redirect()->getTargetUrl();
    request()->merge($this->server->approve($url));

    $user = ($this->provider)()->user();

    expect($user->getId())->toBe('did:plc:alice')
        ->and($user->getNickname())->toBe('alice.example')
        ->and($user->session->pds)->toBe('https://pds.example')
        ->and($user->session->issuer)->toBe('https://auth.example')
        ->and($this->server->loginHint)->toBe('alice.example');
});

it('signs in with a DID', function () {
    expect(($this->signIn)('did:plc:alice')->handle)->toBe('alice.example');
});

it('finds the DID from DNS before asking the handle\'s own site', function () {
    $resolver = new AccountResolver(fn () => null, fn (string $name) => $name === '_atproto.alice.example'
        ? ['unrelated', 'did=did:plc:alice']
        : []);

    expect($resolver->resolve('alice.example')->did)->toBe('did:plc:alice')
        ->and($this->server->requested)->not->toContain('https://alice.example/.well-known/atproto-did');
});

it('checks every server it looks up before contacting it', function () {
    ($this->signIn)();

    expect($this->checkedUrls)->toContain('https://alice.example', 'https://pds.example', 'https://auth.example');
});

it('does not contact a server the app refuses', function (string $refused) {
    $resolver = new AccountResolver(
        fn (string $url) => $url === $refused ? throw new BlueskyException('Refused') : null,
        fn () => [],
    );

    expect(fn () => $resolver->resolve('alice.example'))->toThrow(BlueskyException::class, 'Refused');

    foreach ($this->server->requested as $url) {
        expect($url)->not->toStartWith($refused);
    }
})->with(['https://alice.example', 'https://pds.example', 'https://auth.example']);

it('rejects a handle the account does not claim', function () {
    $this->server->alsoKnownAs = ['at://someone-else.example'];

    expect(fn () => ($this->signIn)())->toThrow(BlueskyException::class);
});

it('rejects text that is not a handle or DID', function (string $account) {
    expect(fn () => ($this->signIn)($account))->toThrow(BlueskyException::class);
    expect($this->server->requested)->toBe([]);
})->with(['', 'alice', 'https://alice.example', 'alice.example/path', 'did:web:localhost:8000', 'did:key:abc']);

it('reports a handle that does not exist', function () {
    expect(fn () => ($this->signIn)('nobody.example'))->toThrow(BlueskyException::class);
});

it('rejects a callback with the wrong state', function () {
    $url = ($this->provider)()->forAccount('alice.example')->redirect()->getTargetUrl();
    request()->merge([...$this->server->approve($url), 'state' => 'forged']);

    expect(fn () => ($this->provider)()->user())->toThrow(InvalidStateException::class);
});

it('rejects a callback used twice', function () {
    ($this->signIn)();

    expect(fn () => ($this->provider)()->user())->toThrow(InvalidStateException::class);
});

it('rejects a callback from a different authorization server', function () {
    $url = ($this->provider)()->forAccount('alice.example')->redirect()->getTargetUrl();
    request()->merge([...$this->server->approve($url), 'iss' => 'https://evil.example']);

    expect(fn () => ($this->provider)()->user())->toThrow(BlueskyException::class);
});

it('reports a cancelled sign-in', function () {
    $url = ($this->provider)()->forAccount('alice.example')->redirect()->getTargetUrl();
    $approved = $this->server->approve($url);
    request()->merge(['error' => 'access_denied', 'state' => $approved['state'], 'iss' => $approved['iss']]);

    expect(fn () => ($this->provider)()->user())->toThrow(BlueskyException::class, 'access_denied');
});

it('rejects a token for a different account', function () {
    $this->server->tokenSubject = 'did:plc:mallory';

    expect(fn () => ($this->signIn)())->toThrow(BlueskyException::class);
});

it('rejects a token without the atproto scope', function () {
    $this->server->grantedScope = 'openid';

    expect(fn () => ($this->signIn)())->toThrow(BlueskyException::class);
});

it('keeps its state apart from other Socialite drivers', function () {
    session(['state' => 'mastodon-state', 'code_verifier' => 'mastodon-verifier']);

    ($this->signIn)();

    expect(session('state'))->toBe('mastodon-state')
        ->and(session('code_verifier'))->toBe('mastodon-verifier');
});

it('does not leave the signing key readable in the browser session', function () {
    ($this->provider)()->forAccount('alice.example')->redirect();

    expect(json_encode(session()->all()))->not->toContain('PRIVATE KEY');
});

it('gives each sign-in its own key', function () {
    expect(($this->signIn)()->key)->not->toBe(($this->signIn)()->key);
});

it('reads the timeline after the browser session has ended', function () {
    $store = new ArraySessionStore(($this->signIn)());
    session()->flush();

    $client = new BlueskyClient($this->config, $this->resolver, $store);

    expect($client->get('app.bsky.feed.getTimeline', ['limit' => 1])->json('feed'))->toHaveCount(1);
});

it('carries on when the server changes its nonce', function () {
    $client = new BlueskyClient($this->config, $this->resolver, new ArraySessionStore(($this->signIn)()));
    $client->get('app.bsky.feed.getTimeline');
    $this->server->rotateNonce();

    expect($client->get('app.bsky.feed.getTimeline')->json('feed'))->toHaveCount(1);
});

it('refreshes a token the server no longer accepts', function () {
    $store = new ArraySessionStore($before = ($this->signIn)());
    $this->server->expireAccessTokens();

    $response = (new BlueskyClient($this->config, $this->resolver, $store))->get('app.bsky.feed.getTimeline');

    expect($response->json('feed'))->toHaveCount(1)
        ->and($this->server->refreshes)->toBe(1)
        ->and($store->session->refreshToken)->not->toBe($before->refreshToken)
        ->and($store->session->key)->toBe($before->key);
});

it('refreshes before a token expires', function () {
    $store = new ArraySessionStore(($this->signIn)());
    $this->travel(20)->minutes();

    (new BlueskyClient($this->config, $this->resolver, $store))->get('app.bsky.feed.getTimeline');

    expect($this->server->refreshes)->toBe(1);
});

it('uses the tokens from another request that refreshed first', function () {
    $store = new ArraySessionStore(($this->signIn)());
    $this->server->expireAccessTokens();
    $store->beforeLock = fn () => (new BlueskyClient($this->config, $this->resolver, $store))->refresh();

    $response = (new BlueskyClient($this->config, $this->resolver, $store))->get('app.bsky.feed.getTimeline');

    expect($response->successful())->toBeTrue()
        ->and($this->server->refreshes)->toBe(1);
});

it('says when the session has been revoked', function () {
    $store = new ArraySessionStore(($this->signIn)());
    $this->server->revoked = true;

    expect(fn () => (new BlueskyClient($this->config, $this->resolver, $store))->refresh())
        ->toThrow(SessionRevokedException::class);
});

it('does not treat a server error as a revoked session', function () {
    $store = new ArraySessionStore($before = ($this->signIn)());
    $this->server->tokenStatus = 503;

    expect(fn () => (new BlueskyClient($this->config, $this->resolver, $store))->refresh())
        ->toThrow(RequestException::class);
    expect($store->session)->toBe($before);
});

it('revokes the session on disconnect', function () {
    $store = new ArraySessionStore(($this->signIn)());

    $endedOnServer = (new BlueskyClient($this->config, $this->resolver, $store))->revoke();

    expect($endedOnServer)->toBeTrue()
        ->and($this->server->revoked)->toBeTrue()
        ->and($store->session)->toBeNull();
});

it('still disconnects when the server cannot revoke the session', function () {
    Exceptions::fake();
    $store = new ArraySessionStore(($this->signIn)());
    $this->server->revocationStatus = 503;

    $endedOnServer = (new BlueskyClient($this->config, $this->resolver, $store))->revoke();

    expect($endedOnServer)->toBeFalse()
        ->and($store->session)->toBeNull();
    Exceptions::assertReported(RequestException::class);
});

it('checks the account\'s server again before each read', function () {
    $store = new ArraySessionStore(($this->signIn)());
    $resolver = new AccountResolver(
        fn (string $url) => $url === 'https://pds.example' ? throw new BlueskyException('Refused') : null,
    );
    $this->server->requested = [];

    expect(fn () => (new BlueskyClient($this->config, $resolver, $store))->get('app.bsky.feed.getTimeline'))
        ->toThrow(BlueskyException::class, 'Refused');
    expect($this->server->requested)->toBe([]);
});

it('restores a session from its stored form', function () {
    $session = ($this->signIn)();

    expect(BlueskySession::fromArray(json_decode(json_encode($session->toArray()), true)))->toEqual($session);
});

it('publishes metadata that matches what it sends, without the private key', function () {
    $metadata = $this->config->metadata();
    $published = json_encode([$metadata, $this->config->jwks()]);

    expect($metadata['client_id'])->toBe('https://bloom.test/oauth/bluesky/client-metadata.json')
        ->and($metadata['redirect_uris'])->toBe(['https://bloom.test/callback'])
        ->and($metadata['scope'])->toBe('atproto')
        ->and($metadata['token_endpoint_auth_method'])->toBe('private_key_jwt')
        ->and($metadata['dpop_bound_access_tokens'])->toBeTrue()
        ->and($this->config->jwks()['keys'][0])->not->toHaveKey('d')
        ->and($published)->not->toContain('PRIVATE');
});
