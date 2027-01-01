<?php

use App\Models\SocialAccount;
use App\Models\User;
use Tests\Support\FakeMastodon;

test('clicking a post in the queue carries on from there', function (string $url, array $newestFirst, int $total, int $left) {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    FakeMastodon::fakeTimelines([[$account, array_map(
        fn (int $i, string $text) => FakeMastodon::status((string) (200 - $i), $text, now()->subMinutes($i + 1)->toIso8601String()),
        array_keys($newestFirst),
        $newestFirst,
    )]]);

    $this->actingAs($user);

    visit($url)
        ->click('[aria-label="Show upcoming posts"]')
        ->assertSee("Up next · {$total} posts")
        ->click('Third post')
        ->wait(1)
        ->click('[aria-label="Show upcoming posts"]')
        ->assertSee("Up next · {$left} posts")
        ->assertSee('Third post')
        ->assertSee('Fourth post')
        ->assertDontSee('Second post')
        ->assertNoJavaScriptErrors();
})->with([
    // Long enough that the feed doesn't loop yet, which would bring the second post back.
    'Loop recent' => ['/feed/loop', ['First post', 'Second post', 'Third post', 'Fourth post', 'Fifth post', 'Sixth post', 'Seventh post', 'Eighth post', 'Ninth post'], 9, 7],
    'Keep up' => ['/feed/keep-up', ['Fourth post', 'Third post', 'Second post', 'First post'], 4, 2],
]);
