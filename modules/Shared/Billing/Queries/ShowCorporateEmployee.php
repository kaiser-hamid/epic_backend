<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\CorporateEmployee;

/**
 * An employee on a company's checkup list as saved now, with their exam group and live checkup bill.
 */
final class ShowCorporateEmployee
{
    public function get(CorporateEmployee $employee): CorporateEmployee
    {
        return $employee->refresh()->load(['group', 'checkupBill']);
    }
}
