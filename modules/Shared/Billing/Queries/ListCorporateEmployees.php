<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * A company's employees (its Employees tab), each with their exam group and live checkup bill. Filters:
 * `filter[search]` (employee ID, name or phone), `filter[group]` (exam group id), `filter[is_active]`
 * (`true` / `false`), `filter[checkup]` (`done`: a live checkup bill; `pending`: none). Sorts: `employee_code`, `name`
 * (default). `per_page` up to 100.
 */
final class ListCorporateEmployees
{
    /**
     * @return LengthAwarePaginator<int, CorporateEmployee>
     */
    public function get(Corporate $corporate, Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(CorporateEmployee::query()->where('corporate_id', $corporate->id)->with(['group', 'checkupBill']), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('employee_code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('group', 'corporate_checkup_group_id'),
                AllowedFilter::exact('is_active'),
                AllowedFilter::callback('checkup', fn (Builder $query, string $checkup) => match ($checkup) {
                    'done' => $query->has('checkupBill'),
                    'pending' => $query->doesntHave('checkupBill'),
                    default => $query,
                }),
            )
            ->allowedSorts('employee_code', 'name')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
