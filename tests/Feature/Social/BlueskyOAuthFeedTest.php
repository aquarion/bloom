<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Bluesky\AccountSessionStore;
use App\Services\Bluesky\BlueskyFeedService;
use App\Services\Bluesky\BlueskyOAuth;
use App\Services\Feed\FeedAggregator;
use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskySession;
use App\Socialite\Bluesky\SessionRevokedException;
use App\Socialite\Bluesky\SigningKey;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Tests\Support\FakeAtproto;

beforeEach(function () {
    Cache::flush();
    config(['services.bluesky.oauth_private_key' => base64_encode(SigningKey::generate()->toPem())]);
    $this->server = (new FakeAtproto(route('bluesky.oauth.metadata'), app(BlueskyOAuth::class)->config()->jwks()))->fake();
    $this->user = User::factory()->withPasskey()->create();

    // Sign in for real against the fake server, so the account's key and tokens are ones it accepts.
    $this->signIn = function (): BlueskySession {
        $resolver = new AccountResolver(fn () => null, fn () => []);
        $oauth = new BlueskyOAuth($resolver);
        request()->setLaravelSession(session()->driver());
        $url = $oauth->provider()->forAccount('alice.example')->redirect()->getTargetUrl();
        request()->merge($this->server->approve($url));

        return $oauth->provider()->user()->session;
    };

    $this->session = ($this->signIn)();
    $this->account = SocialAccount::factory()->for($this->user)->create([
        'provider' => 'bluesky',
        'feed_type' => 'home',
        'instance_url' => $this->session->pds,
        'handle' => '@alice.example',
        'access_token' => null,
        'token_secret' => null,
        'did' => $this->session->did,
        'oauth_session' => $this->session->toArray(),
    ]);
    $this->feeds = app(BlueskyFeedService::class);
});

it('keeps the sign-in encrypted and out of anything sent to the browser', function () {
    $stored = DB::table('social_accounts')->where('id', $this->account->id)->value('oauth_session');

    expect($stored)->not->toContain($this->session->refreshToken)->not->toContain('PRIVATE')
        ->and($this->account->fresh()->oauth_session)->toBe($this->session->toArray())
        ->and($this->account->toArray())->not->toHaveKey('oauth_session')
        ->and($this->account->toArchive())->not->toHaveKey('oauth_session');
});

it('reads the timeline with the stored sign-in', function () {
    expect($this->feeds->getHomeTimeline($this->account)['posts'])->toHaveCount(1);
});

it('asks for several profiles the way atproto expects', function () {
    $this->server->reads = ['app.bsky.actor.getProfiles' => ['profiles' => []]];
    $mention = fn (string $did) => ['handle' => '', 'display_name' => '', 'profile_url' => $did];

    $this->feeds->resolveMentionProfiles(
        [['chip_mentions' => [$mention('did:plc:a'), $mention('did:plc:b')]]],
        $this->account,
    );

    expect($this->server->readQueries)->toBe(['actors=did%3Aplc%3Aa&actors=did%3Aplc%3Ab']);
});

it('carries on when the server changes its nonce', function () {
    $this->feeds->getHomeTimeline($this->account);
    $this->server->rotateNonce();
    Cache::tags(["user:{$this->user->id}"])->flush();

    expect($this->feeds->getHomeTimeline($this->account)['posts'])->toHaveCount(1);
});

it('refreshes an expired token and keeps the new one', function () {
    $this->server->expireAccessTokens();

    expect($this->feeds->getHomeTimeline($this->account)['posts'])->toHaveCount(1)
        ->and($this->server->refreshes)->toBe(1)
        ->and($this->account->fresh()->oauth_session['refreshToken'])->not->toBe($this->session->refreshToken)
        ->and($this->account->fresh()->oauth_session['key'])->toBe($this->session->key);
});

it('uses a token that another request has just refreshed', function () {
    $this->server->expireAccessTokens();
    $stale = SocialAccount::find($this->account->id);
    $this->feeds->getHomeTimeline($this->account);
    Cache::tags(["user:{$this->user->id}"])->flush();

    expect($this->feeds->getHomeTimeline($stale)['posts'])->toHaveCount(1)
        ->and($this->server->refreshes)->toBe(1);
});

it('does not refresh while another request holds the account\'s lock', function () {
    $store = new AccountSessionStore($this->account);
    $other = new AccountSessionStore(SocialAccount::find($this->account->id));

    $store->withLock(function () use ($other) {
        expect(fn () => $other->withLock(fn () => 'ran', wait: 0))->toThrow(ConnectionException::class);
    });

    expect($other->withLock(fn () => 'ran'))->toBe('ran');
});

it('asks the person to reconnect when the sign-in has ended', function () {
    $this->server->expireAccessTokens();
    $this->server->revoked = true;

    expect(fn () => $this->feeds->getHomeTimeline($this->account))->toThrow(SessionRevokedException::class)
        ->and($this->account->fresh()->auth_failed_at)->not->toBeNull();
});

it('does not ask the person to reconnect after a server error', function () {
    $this->server->expireAccessTokens();
    $this->server->tokenStatus = 503;

    expect(fn () => $this->feeds->getHomeTimeline($this->account))->toThrow(RequestException::class)
        ->and($this->account->fresh()->auth_failed_at)->toBeNull();
});

it('clears the reconnect notice once reads work again', function () {
    $this->account->update(['auth_failed_at' => now()]);

    $this->feeds->getHomeTimeline($this->account);

    expect($this->account->fresh()->auth_failed_at)->toBeNull();
});

it('only retries loading an account when that could help', function (Closure $break, bool $retry) {
    $this->server->expireAccessTokens();
    $break($this->server);

    $result = app(FeedAggregator::class)->fetchAccount($this->user, $this->account);

    expect($result['failed'])->toBe($retry);
})->with([
    'sign-in ended' => [fn (FakeAtproto $server) => $server->revoked = true, false],
    'server error' => [fn (FakeAtproto $server) => $server->tokenStatus = 503, true],
]);
