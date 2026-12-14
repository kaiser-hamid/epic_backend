<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * Post Order Discount on a bill with nothing due: its extra discount can't change. A save that keeps it as it is
 * still approves the bill's pending Exam Add discounts.
 */
final class InvoiceHasNoDue extends DomainException
{
    public function __construct()
    {
        parent::__construct('Nothing is due on this invoice, so its discount can\'t change.');
    }

    public function errorCode(): string
    {
        return 'INVOICE_HAS_NO_DUE';
    }

    public function status(): int
    {
        return 409;
    }
}
