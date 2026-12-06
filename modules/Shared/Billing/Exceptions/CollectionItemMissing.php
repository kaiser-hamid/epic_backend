<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's exams need a needle or a container, but the catalog has no active item for it (no active needle or
 * butterfly needle, or the exam's container was deactivated). It's a catalog setup gap, so the bill can't be priced
 * until the item is fixed.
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
