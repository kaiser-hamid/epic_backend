<?php

use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Redis\Connections\Connection;

beforeEach(function () {
    config(['app.debug' => false]);
});

it('reports up when the database answers and no Redis is in use', function () {
    $this->getJson('/up')->assertOk()->assertExactJson(['status' => 'up']);
});

it('reports down when a Redis connection the cache store uses is unreachable', function () {
    config(['cache.default' => 'redis']);
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('command')->with('ping')->andThrow(new RedisException('Connection refused'));
    $redis = Mockery::mock(Redis::class);
    $redis->shouldReceive('connection')->andReturn($connection);
    app()->instance(Redis::class, $redis);

    $this->getJson('/up')->assertInternalServerError()->assertExactJson(['status' => 'down']);
});
