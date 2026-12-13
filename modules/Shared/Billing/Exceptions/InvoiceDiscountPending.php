<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's discount still waits for the cash in-charge, so its price may not change yet (Exam Cancel): decide the
 * discount first.
 */
final class InvoiceDiscountPending extends DomainException
{
    public function __construct()
    {
        parent::__construct('The discount on this invoice is waiting for approval; approve or reject it first.');
    }

    public function errorCode(): string
    {
        return 'APPROVAL_PENDING';
    }

    public function status(): int
    {
        return 409;
    }
}
