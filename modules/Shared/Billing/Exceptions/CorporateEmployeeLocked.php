<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * An employee with a live checkup bill can't be edited or deleted; cancelling the bill (Order Cancel) frees them.
 */
final class CorporateEmployeeLocked extends DomainException
{
    public function __construct()
    {
        parent::__construct('This employee has had their checkup, so their record is locked. Cancel the checkup bill first to change it.');
    }

    public function errorCode(): string
    {
        return 'CORPORATE_EMPLOYEE_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}
