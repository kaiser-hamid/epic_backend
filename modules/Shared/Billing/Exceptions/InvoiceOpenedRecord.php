<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A bill that opened a module's record (a Blood Bank case) cannot be cancelled yet.
 */
final class InvoiceOpenedRecord extends DomainException
{
    public function __construct()
    {
        parent::__construct('This invoice opened a Blood Bank case, so it cannot be cancelled.');
    }

    public function errorCode(): string
    {
        return 'INVOICE_OPENED_RECORD';
    }

    public function status(): int
    {
        return 409;
    }
}
