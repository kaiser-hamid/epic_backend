<?php

namespace Modules\Shared\Support\Contracts;

use Closure;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Lets an Action that creates a record from a form run once per idempotency key: a resubmission waits for the
 * first submission to finish, then runs `$work` again, whose own "already saved under this key?" lookup returns the
 * saved record. A resubmission with different details is refused. The saved record's unique key column stays the
 * lasting guard; this one only stops duplicate work and catches changed resubmissions.
 */
interface IdempotencyGuard
{
    /**
     * @template TResult
     *
     * @param  string  $scope  what is being created, e.g. `sh.billing.create`
     * @param  array<array-key, mixed>  $payload  the submitted details, without the key itself
     * @param  Closure(): TResult  $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return TResult
     *
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function once(string $scope, int $actorId, string $key, array $payload, Closure $work): mixed;
}
