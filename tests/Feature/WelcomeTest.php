<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function mastodonStatus(string $id, string $body): array
{
    return [
        'id' => $id,
        'content' => "<p>{$body}</p>",
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => "https://mastodon.social/@user/{$id}",
        'account' => [
            'display_name' => 'User',
            'acct' => 'user',
            'avatar' => '',
            'emojis' => [],
            'discoverable' => true,
            'bot' => false,
        ],
        'media_attachments' => [],
        'emojis' => [],
        'card' => null,
        'quote' => null,
        'quote_id' => null,
        'tags' => [],
        'in_reply_to_id' => null,
        'reblog' => null,
    ];
}

it('renders the welcome page for guests', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->component('welcome', false)
            ->has('initialPosts')
            ->has('canRegister')
    );
});

it('redirects authenticated users to the feed', function () {
    $user = User::factory()->withPasskey()->create();
    $this->actingAs($user)->get('/')->assertRedirect(route('feed'));
});

it('passes normalised posts from the public timeline', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            mastodonStatus('1', 'Hello Fediverse'),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->component('welcome', false)
            ->where('initialPosts.0.source', 'mastodon')
            ->where('initialPosts.0.body', 'Hello Fediverse')
    );
});

it('tags posts with public_mastodon feed metadata for the source badge', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            mastodonStatus('1', 'Hello Fediverse'),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->component('welcome', false)
            ->where('initialPosts.0.feed_type', 'public_mastodon')
            ->where('initialPosts.0.feed_name', config('feed.welcome_instance'))
    );
});

it('filters out posts with an empty body', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            array_merge(mastodonStatus('1', ''), ['content' => '']),
            mastodonStatus('2', 'Has a body'),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->has('initialPosts', 1)
            ->where('initialPosts.0.body', 'Has a body')
    );
});

it('caches successfully fetched posts', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            mastodonStatus('99', 'Cacheable post'),
        ]),
    ]);

    $this->withoutVite()->get('/');

    expect(Cache::get('welcome.posts.data:'.config('feed.welcome_instance')))->not->toBeNull();
    expect(Cache::has('welcome.posts.fresh:'.config('feed.welcome_instance')))->toBeTrue();
});

it('serves a cached response on the second request without fetching again', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            mastodonStatus('1', 'First fetch'),
        ]),
    ]);

    $this->withoutVite()->get('/');
    $this->withoutVite()->get('/');

    Http::assertSentCount(1);
});

it('serves stale cache when the public timeline fetch fails', function () {
    $stale = [[
        'id' => 'mastodon_cached_1',
        'source' => 'mastodon',
        'source_handle' => '',
        'author_name' => 'Cached User',
        'author_handle' => '@cached@mastodon.social',
        'author_avatar' => '',
        'author_banner' => null,
        'body' => 'Stale cached body',
        'media' => [],
        'created_at' => '2024-01-01T00:00:00.000Z',
        'original_url' => '',
        'link_url' => null,
        'link_title' => null,
        'link_favicon' => null,
        'reply_to' => null,
        'quoted_post' => null,
        'boosted_by' => null,
        'boosted_by_avatar' => null,
        'boosted_by_handle' => null,
        'boosted_by_created_at' => null,
        'emojis' => [],
        'hashtags' => [],
    ]];

    Cache::put('welcome.posts.data:'.config('feed.welcome_instance'), $stale, now()->addDays(7));
    // Omit 'welcome.posts.fresh' so freshness is expired

    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response(null, 500),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->where('initialPosts.0.id', 'mastodon_cached_1')
    );
});

it('falls back to hardcoded posts when cache is empty and fetch fails', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response(null, 500),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->component('welcome', false)
            ->has('initialPosts', 3)
            // Made-up posts mustn't be credited to a real instance.
            ->where('initialPosts.0.feed_name', null)
            ->where('initialPosts.1.feed_name', null)
    );

    expect(Cache::get('welcome.posts.data:'.config('feed.welcome_instance')))->toBeNull();
});

it('never applies mention classification for anonymous welcome page visitors', function () {
    $status = array_merge(mastodonStatus('1', 'Hello @alice check this out'), [
        'mentions' => [
            ['id' => '1', 'username' => 'alice', 'acct' => 'alice', 'url' => 'https://mastodon.social/@alice'],
        ],
    ]);

    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([$status]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->where('initialPosts.0.body', 'Hello @alice check this out')
            ->where('initialPosts.0.chip_mentions', [])
    );
});

it('filters out posts with a content warning', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            array_merge(mastodonStatus('1', 'Spoiler warning post'), ['spoiler_text' => 'Content warning']),
            mastodonStatus('2', 'Has a body'),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->has('initialPosts', 1)
            ->where('initialPosts.0.body', 'Has a body')
    );
});

it('filters out posts with sensitive media', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            array_merge(mastodonStatus('1', 'Sensitive media post'), ['sensitive' => true]),
            mastodonStatus('2', 'Has a body'),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->has('initialPosts', 1)
            ->where('initialPosts.0.body', 'Has a body')
    );
});

it('falls back to hardcoded posts when all fetched posts are filtered out and cache is empty', function () {
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            array_merge(mastodonStatus('1', ''), ['content' => '']),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->component('welcome', false)->has('initialPosts')
    );

    expect(Cache::get('welcome.posts.data:'.config('feed.welcome_instance')))->toBeNull();
    expect(Cache::has('welcome.posts.fresh:'.config('feed.welcome_instance')))->toBeFalse();
});

it('serves stale cache when all fetched posts are filtered out', function () {
    $stale = [[
        'id' => 'mastodon_cached_1',
        'source' => 'mastodon',
        'source_handle' => '',
        'author_name' => 'Cached User',
        'author_handle' => '@cached@mastodon.social',
        'author_avatar' => '',
        'author_banner' => null,
        'body' => 'Stale cached body',
        'media' => [],
        'created_at' => '2024-01-01T00:00:00.000Z',
        'original_url' => '',
        'link_url' => null,
        'link_title' => null,
        'link_favicon' => null,
        'reply_to' => null,
        'quoted_post' => null,
        'boosted_by' => null,
        'boosted_by_avatar' => null,
        'boosted_by_handle' => null,
        'boosted_by_created_at' => null,
        'emojis' => [],
        'hashtags' => [],
    ]];

    Cache::put('welcome.posts.data:'.config('feed.welcome_instance'), $stale, now()->addDays(7));
    // Omit 'welcome.posts.fresh' so freshness is expired

    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            array_merge(mastodonStatus('1', ''), ['content' => '']),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->where('initialPosts.0.id', 'mastodon_cached_1')
    );
});

it('asks only for posts written on the instance when configured to', function (bool $localOnly) {
    config(['feed.welcome_local_only' => $localOnly]);
    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            mastodonStatus('1', 'Hello'),
        ]),
    ]);

    $this->withoutVite()->get('/');

    Http::assertSent(fn ($request) => isset($request->data()['local']) === $localOnly);
})->with([true, false]);

it('only features authors who opted in to discovery, and no bots', function () {
    $withAuthor = function (string $id, string $body, array $author): array {
        $status = mastodonStatus($id, $body);
        $status['account'] = array_merge($status['account'], $author);

        return $status;
    };

    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([
            $withAuthor('1', 'Not discoverable', ['discoverable' => false]),
            $withAuthor('2', 'Never answered', ['discoverable' => null]),
            $withAuthor('3', 'Automated', ['bot' => true]),
            mastodonStatus('4', 'Happy to be featured'),
        ]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->has('initialPosts', 1)
            ->where('initialPosts.0.body', 'Happy to be featured')
    );
});

it('does not serve posts cached from a previously configured instance', function () {
    config(['feed.welcome_instance' => 'old.example']);
    Http::fake([
        'old.example/*' => Http::response([mastodonStatus('1', 'Old instance')]),
        'new.example/*' => Http::response([mastodonStatus('2', 'New instance')]),
    ]);
    $this->withoutVite()->get('/');

    config(['feed.welcome_instance' => 'new.example']);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->where('initialPosts.0.body', 'New instance')
    );
});

it('shows link cards without their preview image, so they fit beneath the sign-up buttons', function () {
    $status = mastodonStatus('1', 'Worth a read');
    $status['card'] = [
        'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'title' => 'An article',
        'description' => 'About something',
        'image' => 'https://example.com/preview.jpg',
    ];

    Http::fake([
        config('feed.welcome_instance').'/api/v1/timelines/public*' => Http::response([$status]),
    ]);

    $this->withoutVite()->get('/')->assertInertia(
        fn ($page) => $page->component('welcome', false)
            ->where('initialPosts.0.link_title', 'An article')
            ->where('initialPosts.0.link_image', null)
            ->where('initialPosts.0.link_youtube_id', null)
    );
});

it('has link preview tags in the initial html', function () {
    Http::fake();

    $this->withoutVite()->get('/')
        ->assertSee('<meta property="og:title" content="'.config('app.name').': social media without the scroll" />', false)
        ->assertSee('<meta property="og:description"', false)
        ->assertSee('<meta property="og:image" content="'.asset('social-card.png').'" />', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image" />', false);

    expect(public_path('social-card.png'))->toBeFile();
});
