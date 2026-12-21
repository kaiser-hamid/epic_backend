<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The collection times (later draws) (Diagnostic System > Configuration > Collection Times). Filters: `filter[search]` (name), `filter[is_active]` (`true` / `false`). Sorts: `sort_order` (default), `name`. `per_page` up to
 * 100.
 */
final class ListCollectionTimes
{
    /**
     * @return LengthAwarePaginator<int, CollectionTime>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(CollectionTime::query(), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('sort_order', 'name')
            ->defaultSort('sort_order', 'name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
