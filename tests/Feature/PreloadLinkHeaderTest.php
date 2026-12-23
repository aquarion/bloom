<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

it('keeps the preload header small enough for the proxy, however many chunks a page has', function () {
    $assets = collect(range(1, 60))->mapWithKeys(fn (int $i) => [
        "https://bloom.test/build/assets/some-quite-long-chunk-name-{$i}-AbCdEf12.js" => ['rel="modulepreload"', 'as="script"'],
    ])->all();

    Vite::shouldReceive('preloadedAssets')->andReturn($assets);
    Route::middleware('web')->get('/_test/preload', fn () => response('ok'));

    $link = $this->get('/_test/preload')->assertOk()->headers->get('Link');

    expect($link)->toContain('some-quite-long-chunk-name-1-')
        ->and(strlen($link))->toBeLessThan(1500);
});
