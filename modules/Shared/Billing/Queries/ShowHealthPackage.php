<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\HealthPackage;

/**
 * A health package as saved now, with its items' catalog entries (for today's rates and totals).
 */
final class ShowHealthPackage
{
    public function get(HealthPackage $package): HealthPackage
    {
        return $package->refresh()->load('items.testItem.department');
    }
}
