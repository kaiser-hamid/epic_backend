<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A bill with money paid on it (at the counter or online) cannot be cancelled: refunds are not supported yet.
 */
final class InvoiceHasPayment extends DomainException
{
    public function __construct()
    {
        parent::__construct('Money was already paid on this invoice, so it cannot be cancelled.');
    }

    public function errorCode(): string
    {
        return 'INVOICE_HAS_PAYMENT';
    }

    public function status(): int
    {
        return 409;
    }
}
