<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The needles and containers on the bill are not the ones its tests need (none added, or tests changed after Add
 * Vacuette). Saving never adds them itself: the cashier presses Add Vacuette again, checks the total and saves.
 */
final class CollectionItemsMismatch extends DomainException
{
    public function __construct()
    {
        parent::__construct('The needles and containers on this bill do not match its tests. Add the vacuette again.');
    }

    public function errorCode(): string
    {
        return 'COLLECTION_ITEMS_MISMATCH';
    }
}
