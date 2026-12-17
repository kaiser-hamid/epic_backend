<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\Billing\Data\CheckupCompanySearchData;
use Modules\Shared\Billing\Models\Corporate;

/**
 * The companies Corp. Pre-health Entry offers: active corporates engaged for the pre-health checkup whose code or name
 * contains the term (case ignored), by name. A blank term lists them all (the bill's company picker is a searchable
 * dropdown over the whole list; companies engaged for the checkup are a few dozen), capped at 500.
 */
final class SearchCheckupCompanies
{
    private const int LIMIT = 500;

    /**
     * @return Collection<int, Corporate>
     */
    public function get(CheckupCompanySearchData $data): Collection
    {
        $term = trim((string) $data->search);

        return Corporate::query()
            ->offeringCheckup()
            ->where('is_active', true)
            ->when($data->id !== null, fn (Builder $query) => $query->whereKey($data->id))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('code', "%{$term}%")
                ->orWhereLike('name', "%{$term}%")))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();
    }
}
