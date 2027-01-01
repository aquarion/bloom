<?php

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the feed page for authenticated users', function () {
    $user = User::factory()->withPasskey()->create();

    $response = $this->actingAs($user)->withoutVite()->get(route('feed.loop'));

    $response->assertInertia(fn ($page) => $page->component('feed', false)
        ->has('accounts')
    );
});

it('passes the user\'s account ids so the frontend can fetch each one directly', function () {
    $user = User::factory()->withPasskey()->create();
    $accounts = SocialAccount::factory()->for($user)->count(2)->create();

    $response = $this->actingAs($user)->withoutVite()->get(route('feed.loop'));

    $response->assertInertia(fn ($page) => $page->component('feed', false)
        ->where('accounts', fn ($value) => collect($value)->pluck('id')->sort()->values()->all()
            === $accounts->pluck('id')->sort()->values()->all())
    );
});

it('redirects guests to login', function () {
    $this->get(route('feed'))->assertRedirect(route('login'));
});

it('passes the persisted cw author whitelist to the feed page', function () {
    $user = User::factory()->withPasskey()->create([
        'feed_preferences' => ['cw_author_whitelist' => ['@alice@mastodon.social']],
    ]);

    $response = $this->actingAs($user)->withoutVite()->get(route('feed.loop'));

    $response->assertInertia(fn ($page) => $page->component('feed', false)
        ->where('cwAuthorWhitelist', ['@alice@mastodon.social'])
    );
});

it('passes the persisted cw label whitelist to the feed page', function () {
    $user = User::factory()->withPasskey()->create([
        'feed_preferences' => ['cw_label_whitelist' => ['generic']],
    ]);

    $this->actingAs($user)->withoutVite()->get(route('feed.loop'))
        ->assertInertia(fn ($page) => $page->component('feed', false)
            ->where('cwLabelWhitelist', ['generic'])
        );
});

it('passes the persisted reduce_motion preference to the feed page', function () {
    $user = User::factory()->withPasskey()->create([
        'feed_preferences' => ['reduce_motion' => true],
    ]);

    $response = $this->actingAs($user)->withoutVite()->get(route('feed.loop'));

    $response->assertInertia(fn ($page) => $page->component('feed', false)
        ->where('reduceMotion', true)
    );
});

it('leaves reduceMotion null on the feed page until the user chooses', function () {
    $user = User::factory()->withPasskey()->create();

    $response = $this->actingAs($user)->withoutVite()->get(route('feed.loop'));

    $response->assertInertia(fn ($page) => $page->component('feed', false)
        ->where('reduceMotion', null)
    );
});

it('renders each mode at its own address', function (string $url, string $mode) {
    $user = User::factory()->withPasskey()->create();

    $this->actingAs($user)->withoutVite()->get($url)
        ->assertInertia(fn ($page) => $page->component('feed', false)
            ->where('mode', $mode)
            ->has('accounts')
        );
})->with([
    'Loop recent' => ['/feed/loop', 'standard'],
    'Keep up' => ['/feed/keep-up', 'sequential'],
]);

it('opens the mode the user played last', function (?string $lastMode, string $route) {
    $user = User::factory()->withPasskey()->create([
        'feed_preferences' => ['last_feed_mode' => $lastMode],
    ]);

    $this->actingAs($user)->get('/feed')
        ->assertRedirect(route($route));
})->with([
    'nothing yet' => [null, 'feed.loop'],
    'Loop recent' => ['standard', 'feed.loop'],
    'Keep up' => ['sequential', 'feed.keep-up'],
]);

it('does not save the mode when a page is only fetched, as the menu prefetches both', function () {
    $user = User::factory()->withPasskey()->create();

    $this->actingAs($user)->withoutVite()->get(route('feed.keep-up'))
        ->assertInertia(fn ($page) => $page->where('lastMode', null));

    expect($user->refresh()->getPreference('last_feed_mode'))->toBeNull();
});

it('sends the old sequential address to Keep up', function () {
    $user = User::factory()->withPasskey()->create();

    $this->actingAs($user)->get('/feed/sequential')->assertRedirect('/feed/keep-up');
});

it('redirects guests from both modes to login', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(['feed.loop', 'feed.keep-up']);
