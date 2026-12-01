<?php

namespace Modules\Shared\Support\Listeners;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Foundation\Events\DiagnosingHealth;
use RuntimeException;
use Throwable;

/**
 * Makes the health check (`GET /up`) answer 500 when the database or a Redis connection the app uses cannot be
 * reached, so uptime monitoring alerts. Redis matters even though locks and idempotency fail open without it:
 * queued work (payment links, search indexing) stops entirely. Only Redis connections that the cache store and the
 * queue are configured to use are checked.
 */
final class CheckInfrastructure
{
    public function __construct(
        private readonly ConnectionResolverInterface $database,
        private readonly Redis $redis,
        private readonly Config $config,
    ) {}

    /**
     * @throws RuntimeException naming the first dependency that is down
     */
    public function handle(DiagnosingHealth $event): void
    {
        try {
            $this->database->connection()->select('select 1');
        } catch (Throwable $exception) {
            throw new RuntimeException('Database unreachable.', previous: $exception);
        }

        foreach ($this->redisConnections() as $connection) {
            try {
                $this->redis->connection($connection)->command('ping');
            } catch (Throwable $exception) {
                throw new RuntimeException("Redis connection [{$connection}] unreachable.", previous: $exception);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function redisConnections(): array
    {
        $connections = [];

        $cacheStore = $this->config->get('cache.stores.'.$this->config->get('cache.default'));

        if (is_array($cacheStore) && ($cacheStore['driver'] ?? null) === 'redis') {
            $connections[] = (string) ($cacheStore['connection'] ?? 'default');
            $connections[] = (string) ($cacheStore['lock_connection'] ?? $cacheStore['connection'] ?? 'default');
        }

        $queue = $this->config->get('queue.connections.'.$this->config->get('queue.default'));

        if (is_array($queue) && ($queue['driver'] ?? null) === 'redis') {
            $connections[] = (string) ($queue['connection'] ?? 'default');
        }

        return array_values(array_unique($connections));
    }
}
