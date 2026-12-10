<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The urgent delivery items (Diagnostic System > Configuration > Urgent Delivery), deleted ones left out. Filters:
 * `filter[search]` (code or name), `filter[is_active]` (`true` / `false`). Sorts: `code`, `name`, `rate`,
 * `urgent_min_lines` (default). `per_page` up to 100.
 */
final class ListUrgentDeliveryItems
{
    /**
     * @return LengthAwarePaginator<int, TestItem>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(TestItem::query()->where('kind', TestItemKind::UrgentDelivery), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('code', 'name', 'rate', 'urgent_min_lines')
            ->defaultSort('urgent_min_lines', 'rate', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
