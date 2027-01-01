<?php

use App\Models\SocialAccount;
use App\Models\User;
use Tests\Support\FakeMastodon;

test('Keep up keeps the last post up at the end, with a badge', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    FakeMastodon::fakeTimelines([
        [$account, [FakeMastodon::status('101', 'Evergreen', now()->subMinutes(5)->toIso8601String())]],
    ]);

    $this->actingAs($user);

    visit('/feed/keep-up')
        ->click('[aria-label="Next"]')
        ->assertSee("You're up to date")
        ->wait(1)
        ->assertSee('Evergreen')
        ->assertNoJavaScriptErrors();
});

test('switching mode explains it, and /feed goes back to the last one', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    FakeMastodon::fakeTimelines([
        [$account, [FakeMastodon::status('101', 'Evergreen', now()->subMinutes(5)->toIso8601String())]],
    ]);

    $this->actingAs($user);

    $page = visit('/feed')
        ->assertPathIs('/feed/loop')
        ->assertSee('then starts again')
        ->click('[aria-label="Dismiss tip"]')
        ->assertDontSee('then starts again')
        ->click('[aria-label="Open navigation"]')
        ->click('Keep up')
        ->assertPathIs('/feed/keep-up')
        ->assertSee('then new ones as they arrive')
        ->wait(1);

    // Requests here share this user object, where real ones each load their own.
    $user->refresh();

    $page->navigate('/feed')
        ->assertPathIs('/feed/keep-up')
        ->assertDontSee('then new ones as they arrive')
        ->assertNoJavaScriptErrors();
});
