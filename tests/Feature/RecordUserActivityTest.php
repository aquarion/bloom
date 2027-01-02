<?php

use App\Models\Passkey;
use App\Models\Tombstone;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;

beforeEach(function () {
    $this->freezeSecond();
});

test('using Bloom while signed in stamps last_active_at and clears a pending warning', function () {
    $user = User::factory()->create([
        'last_active_at' => now()->subDays(85),
        'inactivity_warning_sent_at' => now()->subDays(2),
    ]);
    Passkey::factory()->for($user)->create();

    $this->withoutVite()->actingAs($user)->get(route('feed.loop'))->assertOk();

    $fresh = $user->fresh();
    expect($fresh->last_active_at->equalTo(now()))->toBeTrue();
    expect($fresh->inactivity_warning_sent_at)->toBeNull();
});

test('using Bloom starts tracking an account that has no last_active_at', function () {
    $user = User::factory()->create(['last_active_at' => null]);

    $this->actingAs($user)->get(route('home'))->assertRedirect(route('feed'));

    expect($user->fresh()->last_active_at?->equalTo(now()))->toBeTrue();
});

test('activity is written at most once an hour', function () {
    $recent = now()->subMinutes(59);
    $user = User::factory()->create(['last_active_at' => $recent]);

    $this->actingAs($user)->get(route('home'));
    expect($user->fresh()->last_active_at->equalTo($recent))->toBeTrue();

    $this->travel(1)->minutes();
    $this->actingAs($user->fresh())->get(route('home'));
    expect($user->fresh()->last_active_at->equalTo(now()))->toBeTrue();
});

test('a user who keeps using Bloom without signing in again is not archived', function () {
    $user = User::factory()->create(['last_active_at' => now()->subDays(95)]);

    $this->actingAs($user)->get(route('home'));
    $this->artisan('accounts:tombstone-inactive')->assertSuccessful();

    expect(User::find($user->id))->not->toBeNull();
    expect(Tombstone::count())->toBe(0);
});

test('guests can browse without any activity being recorded', function () {
    $user = User::factory()->create(['last_active_at' => null]);

    $this->withoutVite()->get(route('login'))->assertOk();

    expect($user->fresh()->last_active_at)->toBeNull();
});

test('a failure to record activity is reported without breaking the page', function () {
    Exceptions::fake();
    $user = User::factory()->create(['last_active_at' => null]);

    User::updating(function (): void {
        throw new QueryException('testing', 'update users', [], new RuntimeException('simulated write failure'));
    });

    $this->actingAs($user)->get(route('home'))->assertRedirect(route('feed'));

    Exceptions::assertReported(QueryException::class);

    User::flushEventListeners();
});
