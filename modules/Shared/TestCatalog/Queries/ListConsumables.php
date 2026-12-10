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
 * The consumables: needles, tubes and containers (Diagnostic System > Configuration > Consumables), deleted ones left
 * out. Filters: `filter[search]` (code or name), `filter[consumable_role]`, `filter[is_active]` (`true` / `false`).
 * Sorts: `code`, `name` (default), `rate`. `per_page` up to 100.
 */
final class ListConsumables
{
    /**
     * @return LengthAwarePaginator<int, TestItem>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(TestItem::query()->where('kind', TestItemKind::Consumable), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('consumable_role'),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('code', 'name', 'rate')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
