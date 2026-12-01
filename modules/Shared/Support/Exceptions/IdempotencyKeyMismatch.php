<?php

namespace Modules\Shared\Support\Exceptions;

/**
 * A form was resubmitted under its idempotency key with different details than the request already saved under
 * it. Nothing was saved; the form must be reloaded to start a new record.
 */
final class IdempotencyKeyMismatch extends DomainException
{
    public function __construct()
    {
        parent::__construct('This form was already submitted with different details; reload it to start a new one.');
    }

    public function errorCode(): string
    {
        return 'IDEMPOTENCY_KEY_MISMATCH';
    }

    public function status(): int
    {
        return 409;
    }
}
