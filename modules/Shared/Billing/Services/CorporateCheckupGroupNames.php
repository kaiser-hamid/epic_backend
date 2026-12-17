<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;

/**
 * A company's exam group names are unique within the company, case ignored (deleted groups included).
 */
final class CorporateCheckupGroupNames
{
    public const string TAKEN = 'Another exam group of this company has this name.';

    /**
     * The error for the name, or null when it is free.
     */
    public function error(Corporate $corporate, ?CorporateCheckupGroup $group, string $name): ?string
    {
        $taken = CorporateCheckupGroup::query()
            ->withTrashed()
            ->where('corporate_id', $corporate->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($group !== null, fn ($query) => $query->whereKeyNot($group->id))
            ->exists();

        return $taken ? self::TAKEN : null;
    }
}
