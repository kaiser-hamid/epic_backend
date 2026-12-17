<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\CorporateCheckupGroup;

/**
 * A company's exam group as saved now, with its items' catalog entries (for today's rates and totals) and how many
 * employees have it.
 */
final class ShowCorporateCheckupGroup
{
    public function get(CorporateCheckupGroup $group): CorporateCheckupGroup
    {
        return $group->refresh()->load('items.testItem.department')->loadCount('employees');
    }
}
