<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\Billing\Data\BillableHealthPackagesData;
use Modules\Shared\Billing\Enums\HealthPackageGender;
use Modules\Shared\Billing\Models\HealthPackage;

/**
 * The packages the Health Package Entry form offers: every active one, by name, with its items and today's totals,
 * for the patient's gender when it is given. A package that can't be billed today (an item deactivated, the price above
 * today's total) is listed with `is_billable` false, so the form can say why rather than hide it.
 */
final class ListBillableHealthPackages
{
    /** More than the marketing team keeps active; the form's search narrows them. */
    private const int LIMIT = 500;

    /**
     * @return Collection<int, HealthPackage>
     */
    public function get(BillableHealthPackagesData $data): Collection
    {
        return HealthPackage::query()
            ->where('is_active', true)
            ->when($data->gender !== null, fn ($query) => $query->whereIn(
                'gender',
                array_map(fn (HealthPackageGender $gender): string => $gender->value, HealthPackageGender::suiting($data->gender)),
            ))
            ->with('items.testItem.department')
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();
    }
}
