<?php

use App\Models\SocialAccount;
use App\Models\User;
use Tests\Support\FakeMastodon;

test('sequential mode plays to the end, then waits with navigation available', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    FakeMastodon::fakeTimelines([
        [$account, [FakeMastodon::status('101', 'The only post', now()->subMinutes(5)->toIso8601String())]],
    ]);

    $this->actingAs($user);

    visit('/feed/sequential')
        ->click('[aria-label="Next"]')
        ->assertSee("You're up to date")
        ->click('[aria-label="Open navigation"]')
        ->assertSee('Sequential')
        ->assertNoJavaScriptErrors();
});
