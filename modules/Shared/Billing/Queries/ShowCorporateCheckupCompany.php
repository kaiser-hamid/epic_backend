<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Billing\Models\Corporate;

/**
 * A checkup corporate as saved now, with how many exam groups and employees it has and how many employees had their
 * checkup (a live checkup bill).
 */
final class ShowCorporateCheckupCompany
{
    public function get(Corporate $corporate): Corporate
    {
        return self::withCounts(Corporate::query())->findOrFail($corporate->id);
    }

    /**
     * @param  Builder<Corporate>  $query
     * @return Builder<Corporate>
     */
    public static function withCounts(Builder $query): Builder
    {
        return $query->withCount([
            'groups',
            'employees',
            'employees as checked_up_count' => fn (Builder $employees) => $employees->has('checkupBill'),
        ]);
    }
}
