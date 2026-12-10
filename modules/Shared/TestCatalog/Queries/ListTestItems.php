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
 * The test catalog (Diagnostic System > Configuration > Exams), deleted items, urgent delivery items and consumables
 * (their own lists, `ListUrgentDeliveryItems`, `ListConsumables`) left out. Filters: `filter[search]` (code, name or
 * short name), `filter[department_id]`, `filter[test_type]` (the department's), `filter[kind]`, `filter[is_active]`
 * (`true` / `false`). Sorts: `code`, `name` (default), `rate`, `department_name`. `per_page` up to 100.
 */
final class ListTestItems
{
    /**
     * @return LengthAwarePaginator<int, TestItem>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(TestItem::query()->whereNotIn('kind', [TestItemKind::UrgentDelivery, TestItemKind::Consumable])->with(['department', 'container']), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")
                    ->orWhereLike('short_name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('department_id'),
                AllowedFilter::callback('test_type', fn (Builder $query, string $testType) => $query
                    ->whereHas('department', fn (Builder $query) => $query->where('test_type', $testType))),
                AllowedFilter::exact('kind'),
                AllowedFilter::exact('is_active'),
            )
            ->allowedSorts('code', 'name', 'rate', 'department_name')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
