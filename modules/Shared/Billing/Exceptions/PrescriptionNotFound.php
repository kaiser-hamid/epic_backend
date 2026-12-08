<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill has no prescription photo to show: it was saved before Capture Prescription, or its photos are missing
 * from the files disk.
 */
final class PrescriptionNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('This invoice has no prescription photo.');
    }

    public function errorCode(): string
    {
        return 'PRESCRIPTION_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
