<?php

use App\Contracts\HostResolver;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Bluesky\BlueskyFeedService;
use App\Services\Feed\FeedAggregator;
use Illuminate\Http\Client\Request;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeHostResolver;

const FEED_URI = 'at://did:plc:rude1/app.bsky.feed.generator/blacksky-photos';
const FEED_LINK = 'https://blacksky.community/profile/rude1.blacksky.team/feed/blacksky-photos';

beforeEach(function () {
    Cache::flush();
    app()->instance(HostResolver::class, new FakeHostResolver(['93.184.216.34']));
    $this->user = User::factory()->withPasskey()->create();

    $this->connect = fn (string $server, array $attributes = []): SocialAccount => SocialAccount::factory()->for($this->user)->create([
        'provider' => 'bluesky',
        'feed_type' => 'home',
        'instance_url' => $server,
        'access_token' => 'the-token',
        'token_secret' => 'the-refresh-token',
        ...$attributes,
    ]);

    $this->add = fn (string $link): TestResponse => $this->actingAs($this->user)
        ->post(route('connections.bluesky-feed.store'), ['feed_url' => $link]);

    // Real servers fail when the feed's author is given by handle (seen on staging, #553).
    $this->found = fn () => fn (Request $request) => match (true) {
        str_contains($request->url(), 'getProfiles') => Http::response([
            'profiles' => [['did' => 'did:plc:rude1', 'handle' => 'rude1.blacksky.team']],
        ]),
        $request['feed'] === FEED_URI => Http::response(['view' => [
            'uri' => FEED_URI,
            'displayName' => 'Blacksky Photos',
            'creator' => ['did' => 'did:plc:rude1', 'handle' => 'rude1.blacksky.team'],
        ]]),
        default => Http::response(['error' => 'InternalServerError', 'message' => 'Internal Server Error'], 502),
    };

    $this->savedFeeds = fn () => $this->user->socialAccounts()->where('feed_type', 'bluesky_feed')->get();
});

it('adds a feed from another site, saved under its author\'s permanent ID', function () {
    ($this->connect)('https://bsky.social');
    Http::fake(['bsky.social/*' => ($this->found)()]);

    ($this->add)(FEED_LINK)->assertSessionHas('status', 'bluesky-feed-added');

    expect(($this->savedFeeds)()->sole()->getPreference('feed_uri'))->toBe(FEED_URI);
    // The pasted site itself is never contacted.
    Http::assertNotSent(fn (Request $request) => str_contains(parse_url($request->url(), PHP_URL_HOST), 'blacksky'));
});

it('does not find a feed whose author does not exist', function () {
    ($this->connect)('https://bsky.social');
    Http::fake(['*getProfiles*' => Http::response(['profiles' => []])]);

    ($this->add)(FEED_LINK)->assertSessionHasErrors('feed_url');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'getFeedGenerator'));
});

it('does not add the same feed twice from different links', function () {
    ($this->connect)('https://bsky.social');
    Http::fake(['bsky.social/*' => ($this->found)()]);

    ($this->add)('https://bsky.app/profile/did:plc:rude1/feed/blacksky-photos');
    ($this->add)(FEED_LINK)->assertSessionHas('status', 'bluesky-feed-already-added');

    expect(($this->savedFeeds)())->toHaveCount(1);
});

it('recognises a feed that was saved under its author\'s handle', function () {
    ($this->connect)('https://bsky.social');
    SocialAccount::factory()->for($this->user)
        ->blueskyFeed('at://rude1.blacksky.team/app.bsky.feed.generator/blacksky-photos', 'Blacksky Photos')->create();
    Http::fake(['bsky.social/*' => ($this->found)()]);

    ($this->add)(FEED_URI)->assertSessionHas('status', 'bluesky-feed-already-added');

    expect(($this->savedFeeds)())->toHaveCount(1);
});

it('does not save an address from the server that is not a feed', function () {
    ($this->connect)('https://bsky.social');
    Http::fake(['bsky.social/*' => Http::response(['view' => ['uri' => 'https://evil.example', 'displayName' => 'Photos']])]);

    ($this->add)(FEED_URI)->assertSessionHas('status', 'bluesky-feed-added');

    expect(($this->savedFeeds)()->sole()->getPreference('feed_uri'))->toBe(FEED_URI);
});

it('copes with a failed lookup remembered by an older version of Bloom', function () {
    $account = ($this->connect)('https://bsky.social');
    Cache::put('bluesky:feed-generator:'.md5('https://bsky.social').':'.md5(FEED_URI), false, 300);
    Http::fake(['bsky.social/*' => ($this->found)()]);

    expect(app(BlueskyFeedService::class)->resolveFeedGenerator($account, FEED_URI)['uri'])->toBe(FEED_URI);
});

it('rejects links that are not feeds without looking them up', function () {
    ($this->connect)('https://bsky.social');
    Http::fake();

    ($this->add)('https://bsky.app/profile/alice.example/post/abc')->assertSessionHasErrors('feed_url');

    Http::assertNothingSent();
});

it('tries the other accounts, and reads the feed with the one that found it', function (int $status) {
    ($this->connect)('https://bsky.social');
    $second = ($this->connect)('https://pds.example');
    Http::fake([
        'bsky.social/*getFeedGenerator*' => Http::response(['error' => 'NotFound'], $status),
        '*getTimeline*' => Http::response(['feed' => []]),
        '*getFeed?*' => Http::response(['feed' => []]),
        '*' => ($this->found)(),
    ]);

    ($this->add)(FEED_LINK)->assertSessionHas('status', 'bluesky-feed-added');
    app(FeedAggregator::class)->fetch($this->user->fresh());

    expect(($this->savedFeeds)()->sole()->feedReader($this->user->socialAccounts)->id)->toBe($second->id);
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://pds.example/xrpc/app.bsky.feed.getFeed?'));
    Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://bsky.social/xrpc/app.bsky.feed.getFeed?'));
})->with(['not found there' => 400, 'server down' => 503]);

it('tries another account on the same server when a sign-in has ended', function () {
    ($this->connect)('https://bsky.social', ['access_token' => 'ended']);
    ($this->connect)('https://bsky.social');
    Http::fake(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer ended')
        ? Http::response(['error' => 'InvalidToken'], 401)
        : ($this->found)()($request));

    ($this->add)(FEED_LINK)->assertSessionHas('status', 'bluesky-feed-added');
});

it('reads a feed with the oldest account once the one that found it is disconnected', function () {
    $first = ($this->connect)('https://bsky.social');
    $second = ($this->connect)('https://pds.example');
    $feed = SocialAccount::factory()->for($this->user)->blueskyFeed(FEED_URI)->create();

    expect($feed->feedReader($this->user->socialAccounts()->get())->id)->toBe($first->id);

    $feed->setPreference('reader_id', $second->id);
    expect($feed->feedReader($this->user->socialAccounts()->get())->id)->toBe($second->id);

    $second->delete();
    expect($feed->feedReader($this->user->socialAccounts()->get())->id)->toBe($first->id);
});

it('says when a feed search fails because the server is down', function () {
    ($this->connect)('https://bsky.social');
    Http::fake(['*' => Http::response([], 503)]);

    $this->actingAs($this->user)->getJson(route('connections.bluesky-feeds.search', ['q' => 'cats']))
        ->assertServiceUnavailable()
        ->assertJson(['error' => "Your account's server couldn't run that search. Try again in a few minutes."]);
});

it('says when a feed search fails because the sign-in has ended', function () {
    ($this->connect)('https://bsky.social');
    Http::fake(['*' => Http::response(['error' => 'ExpiredToken'], 400)]);

    $this->actingAs($this->user)->getJson(route('connections.bluesky-feeds.search', ['q' => 'cats']))
        ->assertServiceUnavailable()
        ->assertJson(['error' => "Your account's sign-in has ended. Reconnect it in Connected accounts to search for feeds."]);
});
