<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\Billing\Models\Corporate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Marketing > Corporate Checkups: the corporates engaged for the pre-health checkup (scope `pre_health_checkup` or
 * `both`), with how many exam groups and employees each has and how many employees had their checkup. Filters:
 * `filter[search]` (code, name or phone), `filter[is_active]` (`true` / `false`). Sorts: `code`, `name` (default).
 * `per_page` up to 100.
 */
final class ListCorporateCheckupCompanies
{
    /**
     * @return LengthAwarePaginator<int, Corporate>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(ShowCorporateCheckupCompany::withCounts(Corporate::query()->offeringCheckup()), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('code', 'name')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
