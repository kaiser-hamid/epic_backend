<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\CorporateEmployee;

/**
 * The employee Corp. Pre-health Entry picked, as the form shows them: their details, their company (its address is
 * the patient's), their exam group with its items and today's totals, and their live checkup bill if any.
 */
final class ShowCheckupEmployee
{
    public function get(CorporateEmployee $employee): CorporateEmployee
    {
        return $employee->load(['corporate', 'group.items.testItem.department', 'checkupBill']);
    }
}
