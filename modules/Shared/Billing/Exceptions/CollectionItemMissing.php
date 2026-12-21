<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's exams need a needle or tube that is no longer active in the catalog (one their Vacuette & Needle service
 * items list was deactivated). It's a catalog setup gap, so the bill can't be priced until the item is fixed.
 */
final class CollectionItemMissing extends DomainException
{
    public function errorCode(): string
    {
        return 'COLLECTION_ITEM_MISSING';
    }

    public function status(): int
    {
        return 409;
    }
}
