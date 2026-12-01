<?php

namespace Modules\Shared\Support\Services;

use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use LogicException;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;
use Psr\Log\LoggerInterface;
use RedisException;

/**
 * A RecordLock on the cache store's atomic locks (Redis in every environment but tests). When Redis cannot be
 * reached the work runs without the lock and a warning is logged: the database guards still hold, and a Redis
 * outage must not stop the counter.
 */
final class CacheRecordLock implements RecordLock
{
    public function __construct(
        private readonly Repository $cache,
        private readonly LoggerInterface $logger,
    ) {}

    public function run(string $key, Closure $work, int $seconds = 30, int $waitSeconds = 0): mixed
    {
        $lock = $this->acquire("lock:{$key}", $seconds, $waitSeconds);

        try {
            return $work();
        } finally {
            $this->release($lock);
        }
    }

    /**
     * The lock now held, or null when Redis is unreachable.
     *
     * @throws RequestInProgress
     */
    private function acquire(string $key, int $seconds, int $waitSeconds): ?Lock
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            throw new LogicException('The cache store does not support atomic locks.');
        }

        $lock = $store->lock($key, $seconds);

        try {
            $acquired = $waitSeconds > 0 ? $lock->block($waitSeconds) : $lock->get();
        } catch (LockTimeoutException) {
            throw new RequestInProgress;
        } catch (RedisException $exception) {
            $this->logger->warning('Record lock unavailable, running without it.', ['key' => $key, 'error' => $exception->getMessage()]);

            return null;
        }

        if (! $acquired) {
            throw new RequestInProgress;
        }

        return $lock;
    }

    private function release(?Lock $lock): void
    {
        try {
            $lock?->release();
        } catch (RedisException $exception) {
            $this->logger->warning('Record lock could not be released; it expires on its own.', ['error' => $exception->getMessage()]);
        }
    }
}
