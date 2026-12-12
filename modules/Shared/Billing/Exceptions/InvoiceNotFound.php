<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * No bill of the session's branch has the typed or scanned invoice no.
 */
final class InvoiceNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('No invoice of this branch has this number.');
    }

    public function errorCode(): string
    {
        return 'INVOICE_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
