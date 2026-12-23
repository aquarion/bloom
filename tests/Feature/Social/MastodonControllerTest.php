<?php

use App\Contracts\HostResolver;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Mastodon\MastodonOAuthService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;

uses(RefreshDatabase::class);

it('redirects guests away from mastodon connect', function () {
    $response = $this->post('/auth/mastodon', ['instance_url' => 'https://fosstodon.org']);

    $response->assertRedirect('/login');
});

it('redirects to the mastodon oauth authorize url', function () {
    $user = User::factory()->withPasskey()->create();
    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getAuthorizeUrl')
        ->once()
        ->andReturn('https://fosstodon.org/oauth/authorize?client_id=abc');
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->post('/auth/mastodon', ['instance_url' => 'https://fosstodon.org']);

    $response->assertRedirect('https://fosstodon.org/oauth/authorize?client_id=abc');
    $this->assertEquals('https://fosstodon.org', session('mastodon_instance'));
});

it('prepends https:// to a bare domain', function () {
    $user = User::factory()->withPasskey()->create();
    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getAuthorizeUrl')
        ->once()
        ->with('https://fosstodon.org', Mockery::any())
        ->andReturn('https://fosstodon.org/oauth/authorize?client_id=abc');
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->post('/auth/mastodon', ['instance_url' => 'fosstodon.org']);

    $response->assertRedirect('https://fosstodon.org/oauth/authorize?client_id=abc');
});

it('validates instance_url on redirect', function () {
    $user = User::factory()->withPasskey()->create();

    $response = $this->actingAs($user)
        ->post('/auth/mastodon', ['instance_url' => 'not-a-url']);

    $response->assertSessionHasErrors('instance_url');
});

it('rejects a private/loopback instance URL to prevent SSRF', function () {
    $user = User::factory()->withPasskey()->create();

    foreach (['https://127.0.0.1', 'https://192.168.1.1', 'https://10.0.0.1', 'https://169.254.169.254'] as $url) {
        $response = $this->actingAs($user)
            ->post('/auth/mastodon', ['instance_url' => $url]);

        $response->assertSessionHasErrors('instance_url');
    }
});

it('rejects a hostname resolving to a private IP to prevent SSRF', function () {
    // The suite-wide default resolver (tests/Pest.php) always returns a public IP, so this
    // flow's own SafeInstanceUrl rule would stay unexercised on the resolved-hostname branch
    // without a test that overrides it — the bare-IP cases above never reach that branch.
    $this->app->instance(HostResolver::class, new FakeHostResolver(['169.254.169.254']));
    $user = User::factory()->withPasskey()->create();

    $response = $this->actingAs($user)
        ->post('/auth/mastodon', ['instance_url' => 'https://attacker-controlled.example']);

    $response->assertSessionHasErrors('instance_url');
});

it('returns a validation error when the instance is unreachable', function () {
    $user = User::factory()->withPasskey()->create();
    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getAuthorizeUrl')
        ->once()
        ->andThrow(new RequestException(
            new Illuminate\Http\Client\Response(
                new Response(404, [], '')
            )
        ));
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->post('/auth/mastodon', ['instance_url' => 'https://fosstodon.org']);

    $response->assertSessionHasErrors('instance_url');
});

it('saves a new mastodon account on callback', function () {
    $user = User::factory()->withPasskey()->create();
    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getStoredCredentials')
        ->once()
        ->with('https://fosstodon.org')
        ->andReturn(['client_id' => 'cid', 'client_secret' => 'csecret']);
    $service->shouldReceive('exchangeCode')
        ->once()
        ->andReturn(['access_token' => 'tok', 'handle' => '@testuser@fosstodon.org']);
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->withSession(['mastodon_instance' => 'https://fosstodon.org', 'mastodon_oauth_state' => 'teststate'])
        ->get('/auth/mastodon/callback?code=authcode&state=teststate');

    $response->assertRedirect(route('connections.edit'));
    $response->assertSessionHas('status', 'mastodon-connected');

    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'handle' => '@testuser@fosstodon.org',
        'instance_url' => 'https://fosstodon.org',
    ]);
});

it('allows connecting a second mastodon account on a different instance', function () {
    $user = User::factory()->withPasskey()->create();
    SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getStoredCredentials')->andReturn(['client_id' => 'cid', 'client_secret' => 'csecret']);
    $service->shouldReceive('exchangeCode')->andReturn(['access_token' => 'tok', 'handle' => '@alice@mastodon.social']);
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->withSession(['mastodon_instance' => 'https://mastodon.social', 'mastodon_oauth_state' => 'state'])
        ->get('/auth/mastodon/callback?code=code&state=state');

    $response->assertSessionHas('status', 'mastodon-connected');
    $this->assertDatabaseCount('social_accounts', 2);
});

it('allows connecting accounts with the same handle on different instances', function () {
    $user = User::factory()->withPasskey()->create();
    SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getStoredCredentials')->andReturn(['client_id' => 'cid', 'client_secret' => 'csecret']);
    $service->shouldReceive('exchangeCode')->andReturn(['access_token' => 'tok', 'handle' => '@alice@fosstodon.org']);
    $this->app->instance(MastodonOAuthService::class, $service);

    // Different instance, same handle — should succeed
    $response = $this->actingAs($user)
        ->withSession(['mastodon_instance' => 'https://social.coop', 'mastodon_oauth_state' => 'state'])
        ->get('/auth/mastodon/callback?code=code&state=state');

    $response->assertSessionHas('status', 'mastodon-connected');
    $this->assertDatabaseCount('social_accounts', 2);
});

it('redirects with mastodon-already-connected for a duplicate instance and handle', function () {
    $user = User::factory()->withPasskey()->create();
    SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getStoredCredentials')->andReturn(['client_id' => 'cid', 'client_secret' => 'csecret']);
    $service->shouldReceive('exchangeCode')->andReturn(['access_token' => 'tok', 'handle' => '@alice@fosstodon.org']);
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->withSession(['mastodon_instance' => 'https://fosstodon.org', 'mastodon_oauth_state' => 'state'])
        ->get('/auth/mastodon/callback?code=code&state=state');

    $response->assertSessionHas('status', 'mastodon-already-connected');
    $this->assertDatabaseCount('social_accounts', 1);
});

it('returns a validation error when the mastodon instance connection times out', function () {
    $user = User::factory()->withPasskey()->create();
    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getAuthorizeUrl')
        ->once()
        ->andThrow(new ConnectionException('Connection timed out'));
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->post('/auth/mastodon', ['instance_url' => 'https://fosstodon.org']);

    $response->assertSessionHasErrors('instance_url');
});

it('redirects guests away from mastodon instances', function () {
    $response = $this->get('/auth/mastodon/instances?q=ma');

    $response->assertRedirect('/login');
});

it('returns empty array when query is shorter than 2 characters', function () {
    $user = User::factory()->withPasskey()->create();

    $response = $this->actingAs($user)->get('/auth/mastodon/instances?q=m');

    $response->assertOk();
    $response->assertExactJson([]);
});

it('returns filtered instances matching the query', function () {
    Http::fake([
        'api.joinmastodon.org/servers' => Http::response([
            ['domain' => 'mastodon.social', 'description' => "The original server\r\n"],
            ['domain' => 'fosstodon.org', 'description' => 'Open source focused'],
            ['domain' => 'hachyderm.io', 'description' => 'A tech community'],
        ], 200),
    ]);

    $user = User::factory()->withPasskey()->create();
    $response = $this->actingAs($user)->get('/auth/mastodon/instances?q=ma');

    $response->assertOk();
    $response->assertJson([
        ['name' => 'mastodon.social', 'description' => 'The original server'],
    ]);
    // fosstodon.org does not contain 'ma'
    $this->assertCount(1, $response->json());
});

it('returns empty array when the upstream fetch fails', function () {
    Http::fake([
        'api.joinmastodon.org/servers' => Http::response(null, 503),
    ]);
    Cache::forget('mastodon_servers_list');

    $user = User::factory()->withPasskey()->create();
    $response = $this->actingAs($user)->get('/auth/mastodon/instances?q=ma');

    $response->assertOk();
    $response->assertExactJson([]);
});

it('caches the server list and does not re-fetch on subsequent requests', function () {
    Http::fake([
        'api.joinmastodon.org/servers' => Http::response([
            ['domain' => 'mastodon.social', 'description' => 'The original server'],
        ], 200),
    ]);
    Cache::forget('mastodon_servers_list');

    $user = User::factory()->withPasskey()->create();
    $this->actingAs($user)->get('/auth/mastodon/instances?q=ma');
    $this->actingAs($user)->get('/auth/mastodon/instances?q=ma');

    Http::assertSentCount(1);
});

it('returns at most 8 instances even when more match the query', function () {
    $servers = array_map(
        fn ($i) => ['domain' => "mastodon-{$i}.social", 'description' => 'A mastodon instance'],
        range(1, 12),
    );

    Http::fake(['api.joinmastodon.org/servers' => Http::response($servers, 200)]);
    Cache::forget('mastodon_servers_list');

    $user = User::factory()->withPasskey()->create();
    $response = $this->actingAs($user)->get('/auth/mastodon/instances?q=ma');

    $response->assertOk();
    $this->assertCount(8, $response->json());
});

it('matches instances by description as well as domain', function () {
    Http::fake([
        'api.joinmastodon.org/servers' => Http::response([
            ['domain' => 'fosstodon.org', 'description' => 'Open source focused'],
            ['domain' => 'hachyderm.io', 'description' => 'A tech community'],
        ], 200),
    ]);
    Cache::forget('mastodon_servers_list');

    $user = User::factory()->withPasskey()->create();
    $response = $this->actingAs($user)->get('/auth/mastodon/instances?q=open+source');

    $response->assertOk();
    $response->assertJson([['name' => 'fosstodon.org']]);
    $this->assertCount(1, $response->json());
});

it('redirects to oauth authorize url for mastodon reauth', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
        'auth_failed_at' => now(),
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getAuthorizeUrl')
        ->once()
        ->with('https://fosstodon.org', Mockery::any())
        ->andReturn('https://fosstodon.org/oauth/authorize?client_id=abc');
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->post("/auth/connections/{$account->id}/mastodon");

    $response->assertRedirect('https://fosstodon.org/oauth/authorize?client_id=abc');
    expect(session('mastodon_reauth_account_id'))->toBe($account->id);
});

it('updates the existing mastodon account on reauth callback', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
        'access_token' => 'old-token',
        'auth_failed_at' => now(),
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getStoredCredentials')
        ->andReturn(['client_id' => 'cid', 'client_secret' => 'csecret']);
    $service->shouldReceive('exchangeCode')
        ->andReturn(['access_token' => 'new-token', 'handle' => '@alice@fosstodon.org']);
    $this->app->instance(MastodonOAuthService::class, $service);

    $response = $this->actingAs($user)
        ->withSession([
            'mastodon_instance' => 'https://fosstodon.org',
            'mastodon_oauth_state' => 'state',
            'mastodon_reauth_account_id' => $account->id,
        ])
        ->get('/auth/mastodon/callback?code=code&state=state');

    $response->assertSessionHas('status', 'mastodon-reconnected');
    $this->assertDatabaseCount('social_accounts', 1);

    $account->refresh();
    expect($account->access_token)->toBe('new-token')
        ->and($account->auth_failed_at)->toBeNull();
});

it('does not update a reauth account when the instance does not match the callback', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
        'access_token' => 'old-token',
        'auth_failed_at' => now(),
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getStoredCredentials')
        ->andReturn(['client_id' => 'cid', 'client_secret' => 'csecret']);
    $service->shouldReceive('exchangeCode')
        ->andReturn(['access_token' => 'new-token', 'handle' => '@alice@different.social']);
    $this->app->instance(MastodonOAuthService::class, $service);

    // Callback is for a different instance than the account's instance_url
    $response = $this->actingAs($user)
        ->withSession([
            'mastodon_instance' => 'https://different.social',
            'mastodon_oauth_state' => 'state',
            'mastodon_reauth_account_id' => $account->id,
        ])
        ->get('/auth/mastodon/callback?code=code&state=state');

    // Falls through to fresh connect path
    $response->assertSessionHas('status', 'mastodon-connected');
    $this->assertDatabaseCount('social_accounts', 2);

    $account->refresh();
    expect($account->access_token)->toBe('old-token');
});

it('clears a stale reauth session key on fresh mastodon connect', function () {
    $user = User::factory()->withPasskey()->create();
    $staleAccount = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@stale@fosstodon.org',
        'access_token' => 'stale-token',
    ]);

    $service = Mockery::mock(MastodonOAuthService::class);
    $service->shouldReceive('getAuthorizeUrl')->andReturn('https://mastodon.social/oauth/authorize');
    $this->app->instance(MastodonOAuthService::class, $service);

    // Fresh connect with a stale reauth key in session
    $this->actingAs($user)
        ->withSession(['mastodon_reauth_account_id' => $staleAccount->id])
        ->post('/auth/mastodon', ['instance_url' => 'https://mastodon.social']);

    expect(session('mastodon_reauth_account_id'))->toBeNull();
});

it('returns 403 when mastodon reauth target is not a mastodon account', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'bluesky',
        'instance_url' => 'https://bsky.social',
        'handle' => '@alice.bsky.social',
    ]);

    $response = $this->actingAs($user)
        ->post("/auth/connections/{$account->id}/mastodon");

    $response->assertForbidden();
});

it('rejects a callback whose state does not match', function (array $session) {
    $user = User::factory()->withPasskey()->create();
    Http::fake();

    $this->actingAs($user)
        ->withSession(['mastodon_instance' => 'https://fosstodon.org', ...$session])
        ->get('/auth/mastodon/callback?code=authcode&state=forged')
        ->assertStatus(422);

    Http::assertNothingSent();
    $this->assertDatabaseCount('social_accounts', 0);
})->with([
    'different state' => [['mastodon_oauth_state' => 'expected']],
    'no state stored' => [[]],
]);

it('passes the stored PKCE verifier to the server once', function () {
    $user = User::factory()->withPasskey()->create();
    Http::fake([
        'fosstodon.org/oauth/token' => Http::response(['access_token' => 'tok']),
        'fosstodon.org/api/v1/accounts/verify_credentials' => Http::response(['acct' => 'testuser']),
    ]);

    $this->actingAs($user)
        ->withSession([
            'mastodon_instance' => 'https://fosstodon.org',
            'mastodon_oauth_state' => 'state',
            'mastodon_oauth_code_verifier' => 'the-verifier',
            'mastodon_client_id_https://fosstodon.org' => 'cid',
            'mastodon_client_secret_https://fosstodon.org' => 'csecret',
        ])
        ->get('/auth/mastodon/callback?code=authcode&state=state')
        ->assertSessionHas('status', 'mastodon-connected')
        ->assertSessionMissing('mastodon_oauth_code_verifier');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/oauth/token')
        && str_contains($request->body(), 'code_verifier=the-verifier'));
});
