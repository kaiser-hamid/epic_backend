<?php

namespace Modules\Shared\Support\Exceptions;

/**
 * The same operation on the same record is already running (a double click, or a queued job racing a user's
 * request). Nothing was done; the caller may try again shortly.
 */
final class RequestInProgress extends DomainException
{
    public function __construct()
    {
        parent::__construct('This is already being processed; please wait a moment and try again.');
    }

    public function errorCode(): string
    {
        return 'REQUEST_IN_PROGRESS';
    }

    public function status(): int
    {
        return 409;
    }
}
