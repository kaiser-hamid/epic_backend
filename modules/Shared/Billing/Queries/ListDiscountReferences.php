<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * One Config > Marketing list, deleted entries left out. Filters: `filter[search]` (code, name or phone),
 * `filter[is_active]` (`true` / `false`), `filter[kind]` on the lists with kinds, `filter[scope]` on the corporates. Sorts: `code`, `name` (default).
 * Each entry says whether a bill names it (`is_used`). `per_page` up to 100.
 */
final class ListDiscountReferences
{
    /**
     * @return LengthAwarePaginator<int, Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard>
     */
    public function get(DiscountReferenceType $list, Request $request): LengthAwarePaginator
    {
        $filters = [
            AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->whereLike('code', "%{$search}%")
                ->orWhereLike('name', "%{$search}%")
                ->orWhereLike('phone', "%{$search}%")))->delimiter(''),
            AllowedFilter::exact('is_active'),
        ];

        if ($list->kindEnum() !== null) {
            $filters[] = AllowedFilter::exact('kind');
        }

        if ($list === DiscountReferenceType::Corporate) {
            $filters[] = AllowedFilter::exact('scope');
        }

        return QueryBuilder::for($list->listModelClass(), $request)
            ->allowedFilters(...$filters)
            ->allowedSorts('code', 'name')
            ->defaultSort('name', 'id')
            ->withExists('discountedBills')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }
}
