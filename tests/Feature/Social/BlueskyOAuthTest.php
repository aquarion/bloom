<?php

use App\Contracts\HostResolver;
use App\Services\Bluesky\BlueskyOAuth;
use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskyException;
use App\Socialite\Bluesky\SigningKey;
use Tests\Support\FakeAtproto;
use Tests\Support\FakeHostResolver;

beforeEach(function () {
    config(['services.bluesky.oauth_private_key' => base64_encode(SigningKey::generate()->toPem())]);

    $jwks = $this->getJson('/oauth/bluesky/jwks.json')->json();
    $this->server = new FakeAtproto(route('bluesky.oauth.metadata'), $jwks);
});

it('publishes the client details that sign-in uses', function () {
    $this->getJson('/oauth-client-metadata.json')
        ->assertOk()
        ->assertJsonPath('client_id', url('/oauth-client-metadata.json'))
        ->assertJsonPath('jwks_uri', route('bluesky.oauth.jwks'))
        ->assertJsonPath('redirect_uris', [url('auth/bluesky/callback')]);
});

it('fails when there is no key', function () {
    config(['services.bluesky.oauth_private_key' => null]);

    $this->getJson('/oauth-client-metadata.json')->assertServerError();
});

it('prints a key the app can use', function () {
    Artisan::call('bluesky:oauth-key');
    $key = str(Artisan::output())->after('BLUESKY_OAUTH_PRIVATE_KEY=')->trim()->toString();
    config(['services.bluesky.oauth_private_key' => $key]);

    $this->getJson('/oauth/bluesky/jwks.json')->assertOk()->assertJsonCount(1, 'keys');
});

it('refuses an account on a private address', function () {
    $this->server->fake();
    $this->app->instance(HostResolver::class, new FakeHostResolver(['10.0.0.1']));

    expect(fn () => app(BlueskyOAuth::class)->provider()->forAccount('did:plc:alice')->redirect())
        ->toThrow(BlueskyException::class);
    expect($this->server->requested)->toBe([]);
});

it('allows a server on a public address', function () {
    $this->server->fake();

    expect(app(AccountResolver::class)->authorizationServer('https://auth.example')->issuer)->toBe('https://auth.example');
});
