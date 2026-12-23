<?php

use App\Http\Controllers\Social\BlueskyTrialController;
use Illuminate\Support\Facades\Route;

// Trial only (#538). Remove before release/oauth merges into main.
Route::middleware(['auth', 'passkey.exists'])->prefix('auth/bluesky/trial')->name('bluesky.trial.')->group(function () {
    Route::get('/', [BlueskyTrialController::class, 'index'])->name('index');
    Route::post('/', [BlueskyTrialController::class, 'start'])->name('start');
    Route::get('callback', [BlueskyTrialController::class, 'callback'])->name('callback');
    Route::post('{did}/check', [BlueskyTrialController::class, 'check'])->name('check');
    Route::post('{did}/refresh', [BlueskyTrialController::class, 'refresh'])->name('refresh');
    Route::delete('{did}', [BlueskyTrialController::class, 'disconnect'])->name('disconnect');
});
