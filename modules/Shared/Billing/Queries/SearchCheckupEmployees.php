<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\Billing\Data\CheckupEmployeeSearchData;
use Modules\Shared\Billing\Models\CorporateEmployee;

/**
 * The employees Corp. Pre-health Entry offers for the picked company: its active employees whose name (or employee ID
 * or phone) contains the term, case ignored, by name, at most 20. Those who already had their checkup are listed too,
 * with their live bill (`checkupBill`), so the form shows them as taken rather than missing.
 */
final class SearchCheckupEmployees
{
    private const int LIMIT = 20;

    /**
     * @return Collection<int, CorporateEmployee>
     */
    public function get(CheckupEmployeeSearchData $data): Collection
    {
        $term = trim((string) $data->search);

        return CorporateEmployee::query()
            ->where('corporate_id', $data->corporateId)
            ->where('is_active', true)
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$term}%")
                ->orWhereLike('employee_code', "%{$term}%")
                ->orWhereLike('phone', "%{$term}%")))
            ->with(['group', 'checkupBill'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
