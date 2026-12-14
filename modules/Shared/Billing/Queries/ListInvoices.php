<?php

namespace Modules\Shared\Billing\Queries;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Invoices of the session's branch only. Filters: `filter[invoice_no]`, `filter[patient_id]`, `filter[status]`,
 * `filter[test_type]` (`lab`, `imaging`, `blood_bank`…: bills with at least one line of it), `filter[patient_type]`,
 * `filter[payment_status]` (`PaymentStatus`, e.g. `awaiting_payment` to find online bills not yet paid),
 * `filter[billed_from]` / `filter[billed_to]` (Y-m-d, inclusive), `filter[search]` (patient name, phone,
 * patient no), `filter[has_due]=1` (an active bill not fully paid), `filter[has_refund_due]=1` (money owed back:
 * everything paid on a cancelled bill, or paid past the payable). Sorts: `billed_at` (default newest first), `invoice_no`. Include: `items.testItem`.
 * `per_page` up to 100.
 */
final class ListInvoices
{
    public function __construct(private readonly CurrentBranch $currentBranch) {}

    /**
     * @return LengthAwarePaginator<int, Billing>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        $baseQuery = Billing::query()
            ->where('branch_id', $this->currentBranch->id())
            ->with(['patient', 'referral.doctor', 'items', 'discount']);

        return QueryBuilder::for($baseQuery, $request)
            ->allowedFilters(
                AllowedFilter::exact('invoice_no')->delimiter(''),
                AllowedFilter::exact('patient_id', 'patient_master_id'),
                AllowedFilter::exact('status'),
                AllowedFilter::callback('test_type', fn (Builder $query, string $testType) => $query
                    ->whereHas('items', fn (Builder $query) => $query->where('test_type', $testType))),
                AllowedFilter::exact('patient_type'),
                AllowedFilter::exact('payment_status'),
                AllowedFilter::callback('billed_from', fn (Builder $query, string $date) => $query
                    ->where('billed_at', '>=', $this->date('billed_from', $date)->startOfDay())),
                AllowedFilter::callback('billed_to', fn (Builder $query, string $date) => $query
                    ->where('billed_at', '<=', $this->date('billed_to', $date)->endOfDay())),
                AllowedFilter::callback('has_due', fn (Builder $query, mixed $value) => $this->isOn($value)
                    ? $query->where('status', BillingStatus::Active)->whereColumn('paid_amount', '<', 'amount')
                    : $query),
                AllowedFilter::callback('has_refund_due', fn (Builder $query, mixed $value) => $this->isOn($value)
                    ? $query->where(fn (Builder $query) => $query
                        ->where(fn (Builder $query) => $query->where('status', BillingStatus::Cancelled)->where('paid_amount', '>', 0))
                        ->orWhere(fn (Builder $query) => $query->where('status', BillingStatus::Active)->whereColumn('paid_amount', '>', 'amount')))
                    : $query),
                AllowedFilter::callback('search', fn (Builder $query, string $search) => $query->whereHas('patient', fn (Builder $query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%")
                    ->orWhereLike('patient_no', "%{$search}%")))->delimiter(''),
            )
            ->allowedSorts('billed_at', 'invoice_no')
            ->defaultSort('-billed_at')
            ->allowedIncludes('items.testItem')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();
    }

    private function isOn(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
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
