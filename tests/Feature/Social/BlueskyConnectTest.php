<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Bluesky\BlueskyAuthService;
use App\Services\Bluesky\BlueskyFeedService;
use App\Services\Bluesky\BlueskyOAuth;
use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\SigningKey;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Factory;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\FakeAtproto;

beforeEach(function () {
    Cache::flush();
    config(['services.bluesky.oauth_private_key' => base64_encode(SigningKey::generate()->toPem())]);
    $this->app->instance(AccountResolver::class, new AccountResolver(fn () => null, fn () => []));
    $this->server = (new FakeAtproto(route('bluesky.oauth.metadata'), app(BlueskyOAuth::class)->config()->jwks()))->fake();
    $this->user = User::factory()->withPasskey()->create();
    $this->actingAs($this->user);

    $this->start = fn (): TestResponse => $this->post('/auth/bluesky/oauth', ['handle' => '@alice.example']);
    $this->reconnect = fn (SocialAccount $account): TestResponse => $this->post("/auth/connections/{$account->id}/bluesky/oauth");
    // Approve on the account's server and come back, as a browser would.
    $this->finish = fn (TestResponse $started): TestResponse => $this->get(
        '/auth/bluesky/callback?'.http_build_query($this->server->approve($started->headers->get('Location'))),
    );
    $this->connect = function (): SocialAccount {
        ($this->finish)(($this->start)())->assertSessionHas('status', 'bluesky-connected');

        return $this->user->socialAccounts()->sole();
    };

    $this->appPasswordAccount = fn (array $attributes = [], ?string $did = 'did:plc:alice'): SocialAccount => SocialAccount::factory()
        ->for($this->user)->create([
            'provider' => 'bluesky',
            'instance_url' => 'https://bsky.social',
            'handle' => '@alice.example',
            'access_token' => $did === null ? null : JWT::encode(['sub' => $did], str_repeat('k', 32), 'HS256'),
            'token_secret' => $did === null ? null : 'refresh-jwt',
            'feed_settings' => ['max_posts' => 7],
            ...$attributes,
        ]);
});

it('needs someone to be signed in to Bloom', function (string $method, string $path) {
    auth()->logout();

    $this->{$method}($path)->assertRedirect('/login');
})->with([
    ['post', '/auth/bluesky/oauth'],
    ['post', '/auth/connections/1/bluesky/oauth'],
    ['get', '/auth/bluesky/callback'],
]);

it('connects a new account that can read its feed', function () {
    $account = ($this->connect)();

    expect($account->did)->toBe('did:plc:alice')
        ->and($account->handle)->toBe('@alice.example')
        ->and($account->instance_url)->toBe('https://pds.example')
        ->and($account->access_token)->toBeNull()
        ->and(app(BlueskyFeedService::class)->getHomeTimeline($account)['posts'])->toHaveCount(1);
});

it('explains when a handle cannot be used', function (?string $handle) {
    $this->post('/auth/bluesky/oauth', ['handle' => $handle])->assertSessionHasErrors('handle');
})->with([null, 'not a handle', 'nobody.example']);

it('says when nobody has that handle', function () {
    $this->post('/auth/bluesky/oauth', ['handle' => 'nobody.example'])
        ->assertSessionHasErrors(['handle' => 'Could not find a Bluesky account with that handle.']);
});

it('does not blame the handle when its site is down', function () {
    Http::swap(new Factory);
    Http::fake(['nobody.example/*' => Http::response('', 503)]);

    $this->post('/auth/bluesky/oauth', ['handle' => 'nobody.example'])
        ->assertSessionHasErrors(['handle' => 'nobody.example answered with 503.']);
});

it('tells the connections page which accounts use OAuth', function (?string $key, bool $available) {
    ($this->connect)();
    ($this->appPasswordAccount)(['handle' => '@bob.example'], 'did:plc:bob');
    config(['services.bluesky.oauth_private_key' => $key ?? config('services.bluesky.oauth_private_key')]);

    $this->withoutVite()->get('/settings/connections')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('blueskyOAuthAvailable', $available)
        ->where('connections.0.uses_oauth', true)
        ->where('connections.1.uses_oauth', false)
        ->missing('connections.0.did')
        ->missing('connections.0.oauth_session'));
})->with([
    'with a key' => [null, true],
    'without a key' => ['', false],
]);

it('explains when the account\'s server is down', function () {
    Http::swap(new Factory);
    Http::fake(fn () => Http::failedConnection());

    ($this->start)()->assertSessionHasErrors('handle');
});

it('explains when this copy of Bloom has no key for OAuth', function () {
    config(['services.bluesky.oauth_private_key' => null]);

    ($this->start)()->assertSessionHasErrors('handle');
    $this->get('/auth/bluesky/callback')->assertSessionHas('status', 'bluesky-sign-in-failed');
});

it('adds nothing when someone cancels', function () {
    $approved = $this->server->approve(($this->start)()->headers->get('Location'));

    $this->get('/auth/bluesky/callback?'.http_build_query([
        'error' => 'access_denied', 'state' => $approved['state'], 'iss' => $approved['iss'],
    ]))->assertRedirect(route('connections.edit'))->assertSessionHas('status', 'bluesky-cancelled');

    expect($this->user->socialAccounts()->count())->toBe(0);
});

it('adds nothing when the server cannot finish the sign-in', function () {
    $started = ($this->start)();
    $this->server->tokenStatus = 503;

    ($this->finish)($started)->assertRedirect(route('connections.edit'))
        ->assertSessionHas('status', 'bluesky-sign-in-failed');

    expect($this->user->socialAccounts()->count())->toBe(0);
});

it('rejects a callback that Bloom did not start', function (string $query) {
    ($this->start)();

    $this->get("/auth/bluesky/callback?{$query}")->assertStatus(422);
})->with(['', 'code=x&state=wrong&iss=https://auth.example', 'error=access_denied&state=wrong']);

it('rejects an answer from a different authorization server', function () {
    $approved = $this->server->approve(($this->start)()->headers->get('Location'));

    $this->get('/auth/bluesky/callback?'.http_build_query([...$approved, 'iss' => 'https://evil.example']))
        ->assertSessionHas('status', 'bluesky-sign-in-failed');

    expect($this->user->socialAccounts()->count())->toBe(0);
});

it('reconnects an account and keeps its settings', function () {
    $account = ($this->connect)();
    $account->update(['auth_failed_at' => now(), 'oauth_session' => null, 'feed_settings' => ['max_posts' => 7]]);

    ($this->finish)(($this->reconnect)($account))->assertSessionHas('status', 'bluesky-reconnected');

    $account = $this->user->socialAccounts()->sole();
    expect($account->auth_failed_at)->toBeNull()
        ->and($account->oauth_session)->not->toBeNull()
        ->and($account->getPreference('max_posts'))->toBe(7);
});

it('finds a reconnecting account by its DID after its handle changes', function () {
    $account = ($this->connect)();
    $this->server->handle = 'renamed.example';
    $this->server->alsoKnownAs = ['at://renamed.example'];

    ($this->finish)(($this->reconnect)($account));

    expect($this->user->socialAccounts()->sole()->handle)->toBe('@renamed.example');
});

it('changes nothing when someone reconnects with a different account', function () {
    $account = ($this->connect)();
    $before = $account->oauth_session;
    $started = ($this->reconnect)($account);
    $this->server->tokenSubject = 'did:plc:mallory';

    ($this->finish)($started)->assertSessionHas('status', 'bluesky-sign-in-failed');

    expect($this->user->socialAccounts()->sole()->oauth_session)->toBe($before);
});

it('moves an app password account to OAuth and keeps its settings', function (Closure $start) {
    $account = ($this->appPasswordAccount)();

    ($this->finish)($start->call($this, $account))->assertSessionHas('status', 'bluesky-converted');

    $moved = $this->user->socialAccounts()->sole();
    expect($moved->id)->toBe($account->id)
        ->and($moved->usesBlueskyOAuth())->toBeTrue()
        ->and($moved->access_token)->toBeNull()
        ->and($moved->token_secret)->toBeNull()
        ->and($moved->getPreference('max_posts'))->toBe(7);
})->with([
    'by reconnecting it' => [fn (SocialAccount $account) => ($this->reconnect)($account)],
    'by connecting it again' => [fn (SocialAccount $account) => ($this->start)()],
]);

it('matches an app password account by DID when its handle has changed', function () {
    $account = ($this->appPasswordAccount)(['handle' => '@old-name.example']);

    ($this->finish)(($this->reconnect)($account));

    expect($this->user->socialAccounts()->sole()->handle)->toBe('@alice.example');
});

it('does not move an app password account whose handle now belongs to someone else', function () {
    $old = ($this->appPasswordAccount)(did: 'did:plc:previousowner');

    ($this->finish)(($this->start)())->assertSessionHas('status', 'bluesky-connected');

    expect($old->fresh()->usesBlueskyOAuth())->toBeFalse()
        ->and($this->user->socialAccounts()->count())->toBe(2);
});

it('matches an account restored without its tokens by handle', function () {
    $account = ($this->appPasswordAccount)(did: null);

    ($this->finish)(($this->reconnect)($account));

    expect($this->user->socialAccounts()->sole()->did)->toBe('did:plc:alice');
});

it('leaves other people\'s connections to the same account alone', function () {
    $theirs = SocialAccount::factory()->create([
        'provider' => 'bluesky', 'instance_url' => 'https://bsky.social', 'handle' => '@alice.example', 'access_token' => null,
    ]);

    ($this->connect)();
    ($this->reconnect)($theirs)->assertForbidden();

    expect($theirs->fresh()->did)->toBeNull();
});

it('only reconnects home accounts on Bluesky', function (array $attributes) {
    $account = SocialAccount::factory()->for($this->user)->create($attributes);

    ($this->reconnect)($account)->assertForbidden();
})->with([
    [['provider' => 'mastodon']],
    [['provider' => 'bluesky', 'feed_type' => 'bluesky_feed']],
]);

it('refuses an app password for an account that uses OAuth', function () {
    $account = ($this->connect)();

    $this->patch("/auth/connections/{$account->id}/bluesky", ['app_password' => 'xxxx'])->assertForbidden(); // pragma: allowlist secret
});

it('spots an OAuth account being added again with an app password', function () {
    ($this->connect)();
    $this->mock(BlueskyAuthService::class)->shouldReceive('createSession')->andReturn([
        'access_token' => JWT::encode(['sub' => 'did:plc:alice'], str_repeat('k', 32), 'HS256'),
        'refresh_token' => 'refresh-jwt',
        'handle' => '@alice.example',
    ]);

    $this->post('/auth/bluesky', ['handle' => 'alice.example', 'app_password' => 'xxxx']) // pragma: allowlist secret
        ->assertSessionHas('status', 'bluesky-already-connected');

    expect($this->user->socialAccounts()->count())->toBe(1);
});

it('ends the sign-in on the server when someone disconnects', function () {
    $account = ($this->connect)();

    $this->withSession(['passkey_confirmed_at' => time()])
        ->delete("/auth/connections/{$account->id}")->assertSessionHas('status', 'bluesky-disconnected');

    expect($this->server->revoked)->toBeTrue()->and($account->fresh())->toBeNull();
});

it('disconnects even when the sign-in cannot be ended', function (Closure $break) {
    $account = ($this->connect)();
    $break->call($this, $account);

    $this->withSession(['passkey_confirmed_at' => time()])
        ->delete("/auth/connections/{$account->id}")->assertSessionHas('status', 'bluesky-disconnected');

    expect($account->fresh())->toBeNull();
})->with([
    'server error' => [fn () => $this->server->revocationStatus = 503],
    'already ended' => [fn (SocialAccount $account) => $account->update(['oauth_session' => null])],
    'no key' => [fn () => config(['services.bluesky.oauth_private_key' => null])],
]);
