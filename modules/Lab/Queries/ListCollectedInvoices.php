<?php

namespace Modules\Lab\Queries;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Modules\Lab\Data\CollectedInvoiceRow;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Models\LabSample;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceDirectory;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Patient\Contracts\PatientDirectory;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The Collected list: the invoices of the session's branch the user collected a tube of, each once. The filters look
 * at those tubes only, and so does the collection time shown (the last one). Last collected first by default.
 */
final class ListCollectedInvoices
{
    public function __construct(
        private readonly CurrentBranch $currentBranch,
        private readonly InvoiceDirectory $invoices,
        private readonly PatientDirectory $patients,
    ) {}

    /**
     * @return LengthAwarePaginator<int, CollectedInvoiceRow>
     */
    public function get(User $collector, Request $request): LengthAwarePaginator
    {
        $baseQuery = LabSample::query()
            ->select('lab_order_id')
            ->selectRaw('max(collected_at) as collected_at')
            ->where('status', LabSampleStatus::Collected)
            ->where('collected_by', $collector->id)
            ->whereHas('order', fn (Builder $query) => $query->where('branch_id', $this->currentBranch->id()))
            ->groupBy('lab_order_id')
            ->with('order');

        $rows = QueryBuilder::for($baseQuery, $request)
            ->allowedFilters(
                AllowedFilter::exact('lab_no')->delimiter(''),
                AllowedFilter::callback('invoice_no', fn (Builder $query, string $invoiceNo) => $query
                    ->whereHas('order', fn (Builder $query) => $query->where('billing_id', $this->invoices->idForInvoiceNo(trim($invoiceNo)))))
                    ->delimiter(''),
                AllowedFilter::callback('collected_from', fn (Builder $query, string $date) => $query
                    ->where('collected_at', '>=', $this->date('collected_from', $date)->startOfDay())),
                AllowedFilter::callback('collected_to', fn (Builder $query, string $date) => $query
                    ->where('collected_at', '<=', $this->date('collected_to', $date)->endOfDay())),
            )
            ->allowedSorts('collected_at')
            ->defaultSort('-collected_at', '-lab_order_id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();

        $orders = $rows->getCollection()->pluck('order');
        $invoices = $this->invoices->summaries($orders->pluck('billing_id')->unique()->values()->all());
        $patients = $this->patients->summaries($orders->pluck('patient_master_id')->unique()->values()->all());

        return $rows->through(fn (LabSample $row): CollectedInvoiceRow => new CollectedInvoiceRow(
            $row->lab_order_id,
            $invoices[$row->order->billing_id] ?? null,
            $patients[$row->order->patient_master_id] ?? null,
            $row->collected_at,
        ));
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
