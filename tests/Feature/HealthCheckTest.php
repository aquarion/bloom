<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('health check passes when services are reachable', function () {
    $this->get('/health')->assertOk();
});

test('health check fails when the database is unreachable', function () {
    DB::shouldReceive('select')->andThrow(new RuntimeException('database down'));

    $this->get('/health')->assertStatus(500);
});

test('health check fails when the cache is unreachable', function () {
    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache down'));

    $this->get('/health')->assertStatus(500);
});
