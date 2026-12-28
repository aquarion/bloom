<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('converts boolean reduce_motion preferences to the tri-state values', function () {
    $on = User::factory()->create(['feed_preferences' => ['reduce_motion' => true, 'max_age_days' => 3]]);
    $off = User::factory()->create(['feed_preferences' => ['reduce_motion' => false]]);
    $unset = User::factory()->create(['feed_preferences' => ['max_age_days' => 5]]);

    $migration = require database_path('migrations/2026_12_28_190000_convert_reduce_motion_to_tri_state.php');
    $migration->up();

    expect($on->fresh()->getPreference('reduce_motion'))->toBe('on')
        ->and($on->fresh()->getPreference('max_age_days'))->toBe(3)
        ->and($off->fresh()->getPreference('reduce_motion'))->toBe('system')
        ->and(json_decode(DB::table('users')->where('id', $unset->id)->value('feed_preferences'), true))
        ->not->toHaveKey('reduce_motion');
});

it('is idempotent and reversible', function () {
    $user = User::factory()->create(['feed_preferences' => ['reduce_motion' => 'off']]);

    $migration = require database_path('migrations/2026_12_28_190000_convert_reduce_motion_to_tri_state.php');
    $migration->up();
    expect($user->fresh()->getPreference('reduce_motion'))->toBe('off');

    $migration->down();
    expect($user->fresh()->getPreference('reduce_motion'))->toBeFalse();
});
