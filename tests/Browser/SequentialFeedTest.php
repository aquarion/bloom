<?php

use App\Models\SocialAccount;
use App\Models\User;
use Tests\Support\FakeMastodon;

test('sequential mode keeps the last post up at the end, with a badge', function () {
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

    visit('/feed/sequential')
        ->click('[aria-label="Next"]')
        ->assertSee("You're up to date")
        ->wait(1)
        ->assertSee('Evergreen')
        ->assertNoJavaScriptErrors();
});
