<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's urgent exam lines don't match its urgent delivery item: none for urgent lines, more than one, one
 * without an urgent line, or a count outside its range (DC050 exactly 1, DC100 exactly 2, DC150 3 or more). The quote
 * returns the same message as a warning.
 */
final class UrgentDeliveryMismatch extends DomainException
{
    public const string CODE = 'URGENT_DELIVERY_MISMATCH';

    public function errorCode(): string
    {
        return self::CODE;
    }
}
