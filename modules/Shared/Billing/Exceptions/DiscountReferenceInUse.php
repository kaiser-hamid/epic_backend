<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A Config > Marketing list entry named on a bill is kept for the discount reports: deactivate it instead of deleting.
 */
final class DiscountReferenceInUse extends DomainException
{
    public function __construct()
    {
        parent::__construct('This entry is on bills and cannot be deleted. Deactivate it instead.');
    }

    public function errorCode(): string
    {
        return 'DISCOUNT_REFERENCE_IN_USE';
    }

    public function status(): int
    {
        return 409;
    }
}
