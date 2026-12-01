<?php

use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Store;
use Modules\Shared\Support\Services\CacheRecordLock;
use Psr\Log\NullLogger;

it('runs the work without the lock when Redis cannot be reached', function () {
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('get')->andThrow(new RedisException('Connection refused'));
    $store = Mockery::mock(Store::class, LockProvider::class);
    $store->shouldReceive('lock')->andReturn($lock);

    $recordLock = new CacheRecordLock(new Repository($store), new NullLogger);

    expect($recordLock->run('billing:1:gateway', fn (): string => 'sent'))->toBe('sent');
});
