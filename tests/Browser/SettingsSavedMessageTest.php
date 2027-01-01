<?php

use App\Models\SocialAccount;
use App\Models\User;

test('saving Bloom Settings says so, where it can be seen', function () {
    $this->actingAs(User::factory()->withPasskey()->create());

    $page = visit('/settings/feed')
        ->assertDontSee('Bloom Settings saved.')
        ->press('Save')
        ->assertSee('Bloom Settings saved.');

    // Save is at the bottom of a long page, and the message is at the top.
    $isOnScreen = $page->script('(() => { const box = [...document.querySelectorAll("p")].find((p) => p.textContent.trim() === "Bloom Settings saved.").getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })()');

    expect($isOnScreen)->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

test('saving the feed settings of one account says so', function () {
    $user = User::factory()->withPasskey()->create();
    SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'mastodon',
        'instance_url' => 'https://fosstodon.org',
        'handle' => '@alice@fosstodon.org',
        'auth_failed_at' => null,
    ]);

    $this->actingAs($user);

    visit('/settings/connections')
        ->press('Feed settings')
        ->press('Save')
        ->assertSee('Feed settings saved for that account.')
        ->assertNoJavaScriptErrors();
});
