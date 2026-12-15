<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The package can't be billed today: it is inactive, an item of it is no longer active in the catalog, its price is
 * above what its items cost today, or below what its needles and tubes cost. Marketing fixes the package.
 */
final class HealthPackageNotBillable extends DomainException
{
    public function errorCode(): string
    {
        return 'HEALTH_PACKAGE_NOT_BILLABLE';
    }

    public function status(): int
    {
        return 422;
    }
}
