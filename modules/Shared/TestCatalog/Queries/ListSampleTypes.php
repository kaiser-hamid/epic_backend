<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\TestCatalog\Models\SampleType;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The sample types (Diagnostic System > Configuration > Sample Types). Each with how many test items use it. Filters: `filter[search]` (code or name), `filter[is_active]` (`true` / `false`). Sorts: `code`, `name` (default). `per_page` up to
 * 100.
 */
final class ListSampleTypes
{
    /**
     * @return LengthAwarePaginator<int, SampleType>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(SampleType::query()->withCount('testItems'), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('code', 'name')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
