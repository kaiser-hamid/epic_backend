<?php

namespace Modules\Shared\Notification\Data;

/**
 * One logged error, ready to post: what happened, where in the code, during which request or command, and the log
 * context with personal and secret fields already hidden. `repeats` counts the same error held back since the last
 * alert of it.
 */
final readonly class ErrorAlert
{
    /**
     * @param  list<string>  $trace  the app's own frames first, `path:line Class->method()`
     */
    public function __construct(
        public string $app,
        public string $environment,
        public string $level,
        public string $message,
        public ?string $exceptionClass,
        public ?string $location,
        public array $trace,
        public ?string $origin,
        public ?int $userId,
        public ?string $context,
        public string $occurredAt,
        public int $repeats = 0,
    ) {}
}
