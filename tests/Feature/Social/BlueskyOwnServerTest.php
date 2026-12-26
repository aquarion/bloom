<?php

use App\Contracts\HostResolver;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Bluesky\BlueskyFeedService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Tests\Support\FakeHostResolver;

const OTHER_SERVER = 'https://pds.example';

function blueskyAccountOn(?string $server, ?User $user = null): SocialAccount
{
    return SocialAccount::factory()->for($user ?? User::factory()->withPasskey())->create([
        'provider' => 'bluesky',
        'feed_type' => 'home',
        'instance_url' => $server,
        'access_token' => 'the-token',
        'token_secret' => 'the-refresh-token',
    ]);
}

/**
 * @return array<int, string>
 */
function hostsContacted(): array
{
    return Http::recorded()
        ->map(fn (array $exchange): string => parse_url($exchange[0]->url(), PHP_URL_HOST))
        ->unique()->values()->all();
}

it('sends every request to the account\'s own server', function (Closure $read) {
    Http::fake();

    $read(app(BlueskyFeedService::class), blueskyAccountOn(OTHER_SERVER.'/'));

    expect(hostsContacted())->toBe(['pds.example']);
})->with([
    'timeline' => fn ($feeds, $account) => $feeds->getHomeTimeline($account),
    'feed' => fn ($feeds, $account) => $feeds->getFeed($account, 'at://did:plc:a/app.bsky.feed.generator/x'),
    'thread' => fn ($feeds, $account) => $feeds->getPostThread($account, 'at://did:plc:a/app.bsky.feed.post/x'),
    'popular feeds' => fn ($feeds, $account) => $feeds->searchFeedGenerators($account, null),
    'feed details' => fn ($feeds, $account) => $feeds->resolveFeedGenerator($account, 'at://did:plc:a/app.bsky.feed.generator/x'),
    'mentions' => fn ($feeds, $account) => $feeds->resolveMentionProfiles(
        [['chip_mentions' => [['handle' => '', 'display_name' => '', 'profile_url' => 'did:plc:a']]]],
        $account,
    ),
]);

it('looks up banners on the account\'s own server', function () {
    Http::fake([
        '*getTimeline*' => Http::response(['feed' => [['post' => ['author' => ['did' => 'did:plc:a']]]]]),
        '*' => Http::response(['profiles' => []]),
    ]);

    app(BlueskyFeedService::class)->getHomeTimeline(blueskyAccountOn(OTHER_SERVER));

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), OTHER_SERVER.'/xrpc/app.bsky.actor.getProfiles'));
    expect(hostsContacted())->toBe(['pds.example']);
});

it('uses bsky.social when the account has no server', function () {
    Http::fake();

    app(BlueskyFeedService::class)->getHomeTimeline(blueskyAccountOn(null));

    expect(hostsContacted())->toBe(['bsky.social']);
});

it('does not contact a server that now points at a private address', function () {
    Http::fake();
    $this->app->instance(HostResolver::class, new FakeHostResolver(['10.0.0.1']));

    expect(fn () => app(BlueskyFeedService::class)->getHomeTimeline(blueskyAccountOn(OTHER_SERVER)))
        ->toThrow(ConnectionException::class);
    Http::assertNothingSent();
});

it('looks up a server\'s address once for a page of posts, then again later', function () {
    Http::fake();
    $resolver = $this->mock(HostResolver::class);
    $resolver->shouldReceive('resolve')->twice()->with('pds.example')->andReturn(['203.0.113.10']);
    $feeds = app(BlueskyFeedService::class);
    $account = blueskyAccountOn(OTHER_SERVER);

    $feeds->getHomeTimeline($account);
    $feeds->getPostThread($account, 'at://did:plc:a/app.bsky.feed.post/x');
    $this->travel(61)->seconds();
    $feeds->getPostThread($account, 'at://did:plc:a/app.bsky.feed.post/y');
});

it('keeps feed lists and details separate for each server', function () {
    Http::fake([
        'pds.example/*' => Http::response(['feeds' => []]),
        'bsky.social/*getPopularFeedGenerators*' => Http::response(['feeds' => [['uri' => 'at://did:plc:a/app.bsky.feed.generator/cats', 'displayName' => 'Cats']]]),
        'bsky.social/*getFeedGenerator*' => Http::response(['view' => ['uri' => 'at://did:plc:a/app.bsky.feed.generator/cats', 'displayName' => 'Cats']]),
    ]);
    $feeds = app(BlueskyFeedService::class);

    expect($feeds->searchFeedGenerators(blueskyAccountOn(OTHER_SERVER), null))->toBe([])
        ->and($feeds->searchFeedGenerators(blueskyAccountOn('https://bsky.social'), null))->toHaveCount(1)
        ->and($feeds->resolveFeedGenerator(blueskyAccountOn(OTHER_SERVER), 'at://did:plc:a/app.bsky.feed.generator/cats'))->toBeNull()
        ->and($feeds->resolveFeedGenerator(blueskyAccountOn('https://bsky.social'), 'at://did:plc:a/app.bsky.feed.generator/cats'))->not->toBeNull();
});

it('gives up on a slow server well before the request would be stopped', function () {
    $timeouts = [];
    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        $timeouts[basename(parse_url($request->url(), PHP_URL_PATH))] = $options['timeout'];

        return Http::response(['feed' => [['post' => ['author' => ['did' => 'did:plc:a']]]]]);
    });
    $feeds = app(BlueskyFeedService::class);
    $account = blueskyAccountOn(OTHER_SERVER);

    $feeds->getHomeTimeline($account);
    $feeds->getPostThread($account, 'at://did:plc:a/app.bsky.feed.post/x');

    expect($timeouts)->toBe([
        'app.bsky.feed.getTimeline' => 10,
        'app.bsky.actor.getProfiles' => 5,
        'app.bsky.feed.getPostThread' => 5,
    ]);
});

it('links mentions without looking them up once the time is used up', function () {
    Http::fake();

    $posts = app(BlueskyFeedService::class)->resolveMentionProfiles(
        [['chip_mentions' => [['handle' => '', 'display_name' => '', 'profile_url' => 'did:plc:a']]]],
        blueskyAccountOn(OTHER_SERVER),
        now()->subSecond(),
    );

    expect($posts[0]['chip_mentions'][0]['profile_url'])->toBe('https://bsky.app/profile/did:plc:a');
    Http::assertNothingSent();
});

it('still opens the feed picker when the server cannot list popular feeds', function () {
    Http::fake(['*' => Http::response([], 503)]);
    $account = blueskyAccountOn(OTHER_SERVER);

    $this->withoutVite()->actingAs($account->user)->get(route('connections.bluesky-feeds.browse'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('popularFeeds', []));
});
