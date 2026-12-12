<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A cancelled bill can't be changed.
 */
final class InvoiceIsCancelled extends DomainException
{
    public function __construct()
    {
        parent::__construct('This invoice is cancelled, so it cannot be changed.');
    }

    public function errorCode(): string
    {
        return 'INVOICE_CANCELLED';
    }

    public function status(): int
    {
        return 409;
    }
}
