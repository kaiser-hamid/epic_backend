<?php

namespace Modules\Shared\Notification\Queries;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Notification\Models\SmsLog;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * SMS of the session's branch only. Filters: `filter[status]` (`SmsStatus`), `filter[purpose]` (e.g.
 * `sh.billing.invoice_confirmation`), `filter[created_from]` / `filter[created_to]` (Y-m-d, inclusive, when it was queued),
 * `filter[search]` (phone or subject label, e.g. an invoice no). Sort: `created_at` (default newest first).
 * `per_page` up to 100.
 */
final class ListSmsLogs
{
    public function __construct(private readonly CurrentBranch $currentBranch) {}

    /**
     * @return LengthAwarePaginator<int, SmsLog>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        $baseQuery = SmsLog::query()->where('branch_id', $this->currentBranch->id());

        return QueryBuilder::for($baseQuery, $request)
            ->allowedFilters(
                AllowedFilter::exact('status'),
                AllowedFilter::exact('purpose'),
                AllowedFilter::callback('created_from', fn (Builder $query, string $date) => $query
                    ->where('created_at', '>=', $this->date('created_from', $date)->startOfDay())),
                AllowedFilter::callback('created_to', fn (Builder $query, string $date) => $query
                    ->where('created_at', '<=', $this->date('created_to', $date)->endOfDay())),
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                    ->whereLike('phone', "%{$search}%")
                    ->orWhereLike('subject_label', "%{$search}%")))->delimiter(''),
            )
            ->allowedSorts('created_at')
            ->defaultSort('-created_at', '-id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }

    /**
     * @throws ValidationException
     */
    private function date(string $filter, string $value): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (InvalidFormatException) {
            throw ValidationException::withMessages(["filter.{$filter}" => 'The date must be in Y-m-d format.']);
        }
    }
}
