<?php

namespace Modules\Shared\Support\Contracts;

use Closure;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Runs one operation at a time per key across every web worker and queue worker (e.g. `billing:12:gateway`), so a
 * double click or a job racing a user cannot run the same side effect twice. A guard against wasted work and
 * duplicate side effects only: database constraints and row locks stay the source of truth.
 */
interface RecordLock
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @param  int  $seconds  how long the lock lives if the worker dies while holding it
     * @param  int  $waitSeconds  how long to wait for the lock before giving up; 0 gives up at once
     * @return TResult
     *
     * @throws RequestInProgress when the lock is still held after waiting
     */
    public function run(string $key, Closure $work, int $seconds = 30, int $waitSeconds = 0): mixed;
}
