<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Bluesky\BlueskyFeedService;
use App\Services\Feed\FeedAggregator;
use App\Services\Feed\PostNormalizer;
use App\Services\Mastodon\MastodonFeedService;
use Inertia\Testing\AssertableInertia;

function atprotoAccountOn(?string $server, array $attributes = []): SocialAccount
{
    return SocialAccount::factory()->for(User::factory()->withPasskey())->create([
        'provider' => 'bluesky',
        'instance_url' => $server,
        'handle' => '@alice.example',
        ...$attributes,
    ]);
}

it('knows which accounts are on Bluesky\'s own servers', function (?string $server, bool $hosted) {
    expect(atprotoAccountOn($server)->isHostedByBluesky())->toBe($hosted);
})->with([
    'the default server' => [null, true],
    'bsky.social' => ['https://bsky.social', true],
    'the server behind bsky.social' => ['https://morel.us-east.host.bsky.network', true],
    'another server' => ['https://blacksky.app', false],
    'a lookalike' => ['https://evilbsky.network', false],
    'a lookalike subdomain' => ['https://bsky.social.example', false],
]);

it('does not say a Mastodon account is on Bluesky', function () {
    expect(atprotoAccountOn('https://bsky.social', ['provider' => 'mastodon'])->isHostedByBluesky())->toBeFalse();
});

it('tells the connections page where each account is', function (string $server, bool $hosted) {
    $account = atprotoAccountOn($server);

    $this->actingAs($account->user)->withoutVite()->get('/settings/connections')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('connections.0.hosted_by_bluesky', $hosted));
})->with([['https://bsky.social', true], ['https://pds.example', false]]);

it('marks posts and their threads with where the account is', function (string $server, bool $hosted) {
    $author = ['did' => 'did:plc:bob', 'handle' => 'bob.example'];
    $post = fn (string $id, array $reply = []): array => [
        'uri' => "at://did:plc:bob/app.bsky.feed.post/{$id}",
        'cid' => $id,
        'author' => $author,
        'record' => ['text' => $id, 'createdAt' => now()->toIso8601String(), ...$reply],
        'indexedAt' => now()->toIso8601String(),
    ];
    $root = ['uri' => 'at://did:plc:bob/app.bsky.feed.post/one', 'cid' => 'one'];
    $head = [...$post('one'), 'replyCount' => 1];
    $reply = $post('two', ['reply' => ['root' => $root, 'parent' => $root]]);

    $bluesky = Mockery::mock(BlueskyFeedService::class);
    $bluesky->shouldReceive('getHomeTimeline')->andReturn(['posts' => [['post' => $head]], 'cursor' => null]);
    $bluesky->shouldReceive('resolveMentionProfiles')->andReturnUsing(fn (array $posts): array => $posts);
    $bluesky->shouldReceive('getPostThread')->andReturn(['post' => $head, 'replies' => [
        ['$type' => 'app.bsky.feed.defs#threadViewPost', 'post' => $reply, 'replies' => []],
    ]]);

    $feed = new FeedAggregator(Mockery::mock(MastodonFeedService::class), $bluesky, app(PostNormalizer::class));
    $posts = $feed->fetch(atprotoAccountOn($server)->user)['posts'];

    expect($posts)->toHaveCount(1)
        ->and($posts[0]['hosted_by_bluesky'])->toBe($hosted)
        ->and(array_column($posts[0]['thread'], 'hosted_by_bluesky'))->toBe([$hosted, $hosted]);
})->with([['https://bsky.social', true], ['https://pds.example', false]]);
