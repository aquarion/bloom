<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Feed\FeedAggregator;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeMastodon;
use Tests\Support\FlakyFeedAggregator;

/**
 * Two Mastodon accounts on different instances, each with one distinctive post.
 *
 * @return array{0: User, 1: SocialAccount, 2: SocialAccount}
 */
function userWithTwoMastodonAccounts(): array
{
    $user = User::factory()->withPasskey()->create();
    $first = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    $second = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://second.example',
        'handle' => '@reader@second.example',
    ]);

    FakeMastodon::fakeTimelines([
        [$first, [FakeMastodon::status('101', 'Hello from the first instance', now()->subMinutes(5)->toIso8601String())]],
        [$second, [FakeMastodon::status('201', 'Hello from the second instance', now()->subMinutes(10)->toIso8601String())]],
    ]);

    return [$user, $first, $second];
}

test('posts from every connected account load into the feed', function () {
    [$user] = userWithTwoMastodonAccounts();

    $this->actingAs($user);

    // Whichever account answers first becomes the current post, so check the queue
    // panel (current post + everything queued) rather than what's on screen.
    visit('/feed')
        ->click('[aria-label="Show upcoming posts"]')
        ->assertSee('Up next · 2 posts')
        ->assertSee('Hello from the first instance')
        ->assertSee('Hello from the second instance')
        ->assertDontSee('retrying')
        ->assertNoJavaScriptErrors();
});

test('an account whose fetch fails once is retried and its posts still arrive', function () {
    [$user, , $second] = userWithTwoMastodonAccounts();

    $this->app->instance(FeedAggregator::class, FlakyFeedAggregator::failing([$second->id => 1]));
    $this->actingAs($user);

    visit('/feed')
        ->click('[aria-label="Show upcoming posts"]')
        ->assertSee('Up next · 2 posts')
        ->assertSee('Hello from the first instance')
        ->assertSee('Hello from the second instance')
        ->assertDontSee('retrying');
});

test('an account whose provider fails once is retried and its posts still arrive', function () {
    $user = User::factory()->withPasskey()->create();
    SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://flaky.example',
        'handle' => '@reader@flaky.example',
    ]);

    Http::fake([
        'https://flaky.example/api/v1/timelines/home*' => Http::sequence()
            ->push(null, 503)
            ->push([FakeMastodon::status('301', 'Hello after the outage', now()->subMinutes(5)->toIso8601String())])
            ->whenEmpty(Http::response([])),
        '*' => Http::response([], 404),
    ]);

    $this->actingAs($user);

    visit('/feed')
        ->click('[aria-label="Show upcoming posts"]')
        ->assertSee('Hello after the outage')
        ->assertDontSee('retrying');
});

test('an account that keeps failing shows the retrying notice while other accounts still play', function () {
    [$user, , $second] = userWithTwoMastodonAccounts();

    // More failures than useFeedQueue's MAX_ACCOUNT_RETRIES, so the account never recovers.
    $this->app->instance(FeedAggregator::class, FlakyFeedAggregator::failing([$second->id => 10]));
    $this->actingAs($user);

    visit('/feed')
        ->assertSee("Couldn't load 1 account — retrying…")
        ->click('[aria-label="Show upcoming posts"]')
        ->assertSee('Up next · 1 posts')
        ->assertSee('Hello from the first instance')
        ->assertDontSee('Hello from the second instance');
});

test('the loading spinner clears while the opening post is still playing', function (array $status, array $replies) {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    Http::fake([
        'https://first.example/api/v1/statuses/101/context' => Http::response(['ancestors' => [], 'descendants' => $replies]),
    ]);
    FakeMastodon::fakeTimelines([[$account, [$status]]]);

    $this->actingAs($user);

    // The assertions give up well before the post's 8 seconds are over.
    visit('/feed')
        ->assertAttribute('[data-testid="initial-load-overlay"]', 'aria-hidden', 'true')
        ->assertSee('Evergreen')
        ->assertNoJavaScriptErrors();
})->with([
    'an image post' => fn () => [
        FakeMastodon::status('101', 'Evergreen', now()->subMinutes(5)->toIso8601String(), [
            'media_attachments' => [[
                'id' => '1',
                'type' => 'image',
                'url' => 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
                'preview_url' => null,
                'description' => 'A tiny picture',
            ]],
        ]),
        [],
    ],
    'a thread' => fn () => [
        FakeMastodon::status('101', 'Evergreen', now()->subMinutes(5)->toIso8601String(), ['replies_count' => 1]),
        [FakeMastodon::status('102', 'Continued', now()->subMinutes(4)->toIso8601String(), ['in_reply_to_id' => '101'])],
    ],
]);

test('the feed goes back to the beginning after the last post', function (array $texts, string $afterLast) {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    FakeMastodon::fakeTimelines([[$account, array_map(
        fn (int $i, string $text) => FakeMastodon::status((string) (200 - $i), $text, now()->subMinutes($i + 1)->toIso8601String()),
        array_keys($texts),
        $texts,
    )]]);

    $this->actingAs($user);

    $page = visit('/feed');

    foreach ($texts as $text) {
        $page->assertSee($text)->click('[aria-label="Next"]')->wait(1);
    }

    $page->assertSee($afterLast)
        ->assertDontSee('No posts')
        ->assertNoJavaScriptErrors();
})->with([
    'several posts' => [['Newest', 'Middle', 'Oldest'], 'Newest'],
    'only one post' => [['Lonely'], 'Lonely'],
]);
