<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The report groups (Diagnostic System > Configuration > Report Groups). Each with how many test items use it. Filters: `filter[search]` (name or report header), `filter[is_active]` (`true` / `false`). Sorts: `sort_order` (default), `name`. `per_page` up to
 * 100.
 */
final class ListReportGroups
{
    /**
     * @return LengthAwarePaginator<int, ReportGroup>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(ReportGroup::query()->withCount('testItems'), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('report_header', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('sort_order', 'name')
            ->defaultSort('sort_order', 'name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
