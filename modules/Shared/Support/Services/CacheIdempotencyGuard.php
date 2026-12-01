<?php

namespace Modules\Shared\Support\Services;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Psr\Log\LoggerInterface;
use RedisException;

/**
 * An IdempotencyGuard on the cache store. Submissions under one key (per user) run one at a time behind a
 * RecordLock; a later one waits up to 10 seconds for the earlier one. A fingerprint of the details is kept for a
 * day, and only once the work succeeded, so a submission refused by a business rule can be corrected and resent
 * under the same key. When Redis cannot be reached the work runs unguarded and the record's unique key column still
 * stops a duplicate.
 */
final class CacheIdempotencyGuard implements IdempotencyGuard
{
    private const int REMEMBER_SECONDS = 86_400;

    public function __construct(
        private readonly RecordLock $recordLock,
        private readonly Repository $cache,
        private readonly LoggerInterface $logger,
    ) {}

    public function once(string $scope, int $actorId, string $key, array $payload, Closure $work): mixed
    {
        $cacheKey = "idempotency:{$scope}:{$actorId}:{$key}";
        $fingerprint = hash('sha256', json_encode($this->canonical($payload), JSON_THROW_ON_ERROR));

        return $this->recordLock->run($cacheKey, function () use ($cacheKey, $fingerprint, $work): mixed {
            $savedFingerprint = $this->savedFingerprint($cacheKey);

            if ($savedFingerprint !== null && ! hash_equals($savedFingerprint, $fingerprint)) {
                throw new IdempotencyKeyMismatch;
            }

            $result = $work();

            $this->remember($cacheKey, $fingerprint);

            return $result;
        }, seconds: 60, waitSeconds: 10);
    }

    /**
     * The payload with every map's keys sorted, so the same details always hash alike.
     *
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => is_array($item) ? $this->canonical($item) : $item, $value);
    }

    private function savedFingerprint(string $cacheKey): ?string
    {
        try {
            $fingerprint = $this->cache->get($cacheKey);
        } catch (RedisException $exception) {
            $this->logger->warning('Idempotency fingerprint unavailable.', ['key' => $cacheKey, 'error' => $exception->getMessage()]);

            return null;
        }

        return is_string($fingerprint) ? $fingerprint : null;
    }

    private function remember(string $cacheKey, string $fingerprint): void
    {
        try {
            $this->cache->put($cacheKey, $fingerprint, self::REMEMBER_SECONDS);
        } catch (RedisException $exception) {
            $this->logger->warning('Idempotency fingerprint not saved.', ['key' => $cacheKey, 'error' => $exception->getMessage()]);
        }
    }
}
