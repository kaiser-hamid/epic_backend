<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\TestCatalog\Models\Department;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The test catalog's departments (Diagnostic System > Configuration > Departments), each with how many test items
 * are under it. Filters: `filter[search]` (code or name), `filter[test_type]`, `filter[kind]`, `filter[is_active]`
 * (`true` / `false`). Sorts: `code`, `name` (default). `per_page` up to 100.
 */
final class ListDepartments
{
    /**
     * @return LengthAwarePaginator<int, Department>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(Department::query()->withCount('testItems'), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('test_type'),
                AllowedFilter::exact('kind'),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('code', 'name')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
