<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('health check passes when services are reachable', function () {
    $this->get('/health')->assertOk();
});

test('health check fails when the database is unreachable', function () {
    $database = DB::getFacadeRoot();
    DB::shouldReceive('select')->once()->andThrow(new RuntimeException('database down'));

    $this->get('/health')->assertStatus(500);

    // RefreshDatabase's teardown needs the real manager back.
    DB::swap($database);
});

test('health check fails when the cache is unreachable', function () {
    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache down'));

    $this->get('/health')->assertStatus(500);
});
