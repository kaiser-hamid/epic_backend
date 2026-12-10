<?php

namespace Modules\Shared\TestCatalog\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;
use Modules\Shared\TestCatalog\Models\Department;

/**
 * A new urgent delivery item goes under the Service Charges department, which is missing or inactive.
 */
final class ServiceChargesDepartmentMissing extends DomainException
{
    public function __construct()
    {
        parent::__construct('The Service Charges department ('.Department::SERVICE_CHARGES.') is missing or inactive; activate it first.');
    }

    public function errorCode(): string
    {
        return 'SERVICE_CHARGES_DEPARTMENT_MISSING';
    }

    public function status(): int
    {
        return 409;
    }
}
