<?php

use App\Contracts\HostResolver;
use App\Models\User;
use App\Services\Bluesky\BlueskyOAuth;
use App\Services\Bluesky\TrialSessionStore;
use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskySession;
use App\Socialite\Bluesky\SigningKey;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Tests\Support\FakeAtproto;
use Tests\Support\FakeHostResolver;

beforeEach(function () {
    config(['services.bluesky.oauth_private_key' => base64_encode(SigningKey::generate()->toPem())]);
    $this->user = User::factory()->withPasskey()->create();

    $jwks = $this->getJson('/oauth/bluesky/jwks.json')->json();
    $this->server = new FakeAtproto(route('bluesky.oauth.metadata'), $jwks);
});

it('publishes the client details that sign-in uses', function () {
    $this->getJson('/oauth/bluesky/client-metadata.json')
        ->assertOk()
        ->assertJsonPath('client_id', route('bluesky.oauth.metadata'))
        ->assertJsonPath('jwks_uri', route('bluesky.oauth.jwks'))
        ->assertJsonPath('redirect_uris', [route('bluesky.trial.callback')]);
});

it('fails when there is no key', function () {
    config(['services.bluesky.oauth_private_key' => null]);

    $this->getJson('/oauth/bluesky/client-metadata.json')->assertServerError();
});

it('prints a key the app can use', function () {
    Artisan::call('bluesky:oauth-key');
    $key = str(Artisan::output())->after('BLUESKY_OAUTH_PRIVATE_KEY=')->trim()->toString();
    config(['services.bluesky.oauth_private_key' => $key]);

    $this->getJson('/oauth/bluesky/jwks.json')->assertOk()->assertJsonCount(1, 'keys');
});

it('requires signing in to Bloom', function () {
    $this->get('/auth/bluesky/trial')->assertRedirect('/login');
});

it('refuses an account on a private address', function () {
    $this->server->fake();
    $this->app->instance(HostResolver::class, new FakeHostResolver(['10.0.0.1']));

    $this->actingAs($this->user)->post('/auth/bluesky/trial', ['handle' => 'did:plc:alice'])
        ->assertRedirect(route('bluesky.trial.index'));

    expect(session('result'))->toStartWith('Failed')
        ->and($this->server->requested)->toBe([]);
});

it('allows a server on a public address', function () {
    $this->server->fake();

    expect(app(AccountResolver::class)->authorizationServer('https://auth.example')->issuer)->toBe('https://auth.example');
});

it('stores a session encrypted, for one user only', function () {
    $session = new BlueskySession(
        'did:plc:alice', 'alice.example', 'https://pds.example', 'https://auth.example',
        'atproto', 'the-access-token', 'the-refresh-token', 0, 'the-key',
    );
    (new TrialSessionStore($this->user->id, 'did:plc:alice'))->save($session);

    expect((new TrialSessionStore($this->user->id, 'did:plc:alice'))->load())->toEqual($session)
        ->and((new TrialSessionStore($this->user->id + 1, 'did:plc:alice'))->load())->toBeNull()
        ->and(Cache::get("bluesky-trial:{$this->user->id}:did:plc:alice"))->not->toContain('the-refresh-token');

    $this->actingAs($this->user)->get('/auth/bluesky/trial')->assertOk()->assertSee('alice.example');
});

it('connects, reads, refreshes and disconnects an account', function () {
    $this->server->fake();
    $this->app->instance(AccountResolver::class, new AccountResolver(fn () => null, fn () => []));
    $this->actingAs($this->user);
    $trial = '/auth/bluesky/trial';

    $authorizeUrl = $this->post($trial, ['handle' => 'alice.example'])->headers->get('Location');
    $this->get("{$trial}/callback?".http_build_query($this->server->approve($authorizeUrl)))->assertRedirect($trial);
    expect(session('result'))->toStartWith('Connected alice.example');

    $this->post("{$trial}/did:plc:alice/check")->assertRedirect($trial);
    // The fake server knows no feeds or feed authors, so this shows only what was tried.
    expect(session('result'))->toContain('app.bsky.feed.getTimeline: 200 OK')
        ->toContain('Discover (listed no popular feeds)')
        ->toContain('Blacksky photos')
        ->and(substr_count(session('result'), 'app.bsky.feed.getFeed:'))->toBe(1);

    $this->post("{$trial}/did:plc:alice/refresh")->assertRedirect($trial);
    expect(session('result'))->toStartWith('Refreshed alice.example')
        ->and($this->server->refreshes)->toBe(1);

    $this->delete("{$trial}/did:plc:alice")->assertRedirect($trial);
    expect($this->server->revoked)->toBeTrue()
        ->and(TrialSessionStore::didsFor($this->user->id))->toBe([]);
});

it('says so when another request is already refreshing', function () {
    $this->mock(BlueskyOAuth::class)->shouldReceive('client')->andThrow(new LockTimeoutException);

    $this->actingAs($this->user)->post('/auth/bluesky/trial/did:plc:alice/refresh')
        ->assertRedirect(route('bluesky.trial.index'));

    expect(session('result'))->toStartWith('Failed: LockTimeoutException');
});
