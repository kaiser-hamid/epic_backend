<?php

namespace Modules\Shared\Printing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\Printing\Models\BarcodeLabel;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The barcode and label designs. Filters: `filter[search]` (code or name), `filter[type]` (`barcode` / `label`).
 * Sorts: `code`, `name` (default), `type`, `updated_at`. `per_page` up to 100.
 */
final class ListBarcodeLabels
{
    /**
     * @return LengthAwarePaginator<int, BarcodeLabel>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        return QueryBuilder::for(BarcodeLabel::query(), $request)
            ->allowedFilters(
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")))->delimiter(''),
                AllowedFilter::exact('type'),
            )
            ->allowedSorts('code', 'name', 'type', 'updated_at')
            ->defaultSort('name', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
