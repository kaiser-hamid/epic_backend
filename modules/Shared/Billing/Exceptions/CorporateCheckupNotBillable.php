<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The employee can't be billed today: they, their company or their exam group is inactive, or the group can't be
 * billed (an item no longer active in the catalog, the price above what its items cost today or below its needles and
 * tubes). Marketing fixes it.
 */
final class CorporateCheckupNotBillable extends DomainException
{
    public function errorCode(): string
    {
        return 'CORPORATE_CHECKUP_NOT_BILLABLE';
    }

    public function status(): int
    {
        return 422;
    }
}
