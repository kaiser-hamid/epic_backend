<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\Billing\Models\HealthPackage;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Marketing > Health Packages: every package with its items. Filters: `filter[search]` (name),
 * `filter[is_active]` (`true` / `false`), `filter[gender]` (`male` / `female` / `both`). Sorts: `name` (default), `package_price`, `created_at`. `per_page` up to
 * 100.
 */
final class ListHealthPackages
{
    /**
     * @return LengthAwarePaginator<int, HealthPackage>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(HealthPackage::query()->with('items.testItem.department'), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->whereLike('name', "%{$search}%"))->delimiter(''),
                AllowedFilter::exact('is_active'),
                AllowedFilter::exact('gender'),
            )
            ->allowedSorts('name', 'package_price', 'created_at')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
