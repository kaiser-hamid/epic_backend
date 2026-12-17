<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Marketing > Discount Policies: the discount table, in its order (`sort_order`, then name). Filters:
 * `filter[patient_type]`, `filter[is_active]` (`true` / `false`). `per_page` up to 100.
 */
final class ListDiscountPolicies
{
    /**
     * @return LengthAwarePaginator<int, DiscountPolicy>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(DiscountPolicy::class, $request)
            ->allowedFilters(
                AllowedFilter::exact('patient_type'),
                AllowedFilter::exact('is_active'),
            )
            ->defaultSort('sort_order', 'name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
