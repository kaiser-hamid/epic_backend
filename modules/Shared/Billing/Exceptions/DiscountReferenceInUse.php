<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A Config > Marketing list entry named on a bill is kept for the discount reports (and a corporate with checkup groups
 * or employees for its checkups): deactivate it instead of deleting.
 */
final class DiscountReferenceInUse extends DomainException
{
    public function __construct(string $message = 'This entry is on bills and cannot be deleted. Deactivate it instead.')
    {
        parent::__construct($message);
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
