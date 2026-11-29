<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's patient type must be paid in full at the counter (Corporate), but less than the payable was paid.
 */
final class DueNotAllowed extends DomainException
{
    public function __construct()
    {
        parent::__construct('This patient type must pay the full amount; the bill cannot be left due.');
    }

    public function errorCode(): string
    {
        return 'DUE_NOT_ALLOWED';
    }
}
