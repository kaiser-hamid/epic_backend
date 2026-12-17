<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * One checkup per employee: the employee already has a live (not cancelled) Corp. Pre-health Entry bill.
 */
final class CorporateCheckupAlreadyTaken extends DomainException
{
    public function __construct(string $invoiceNo)
    {
        parent::__construct("This employee has already had their checkup (bill {$invoiceNo}).");
    }

    public function errorCode(): string
    {
        return 'CORPORATE_CHECKUP_ALREADY_TAKEN';
    }

    public function status(): int
    {
        return 409;
    }
}
