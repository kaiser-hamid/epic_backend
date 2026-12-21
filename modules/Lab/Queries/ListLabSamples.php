<?php

namespace Modules\Lab\Queries;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Modules\Lab\Data\LabSampleRow;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Models\LabSample;
use Modules\Shared\Billing\Contracts\InvoiceDirectory;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Patient\Contracts\PatientDirectory;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The Pending and Collected lists (`filter[status]`) of the session's branch: tubes by department, urgency, bill
 * date (`billed_from`/`billed_to`, the day the tube was numbered) or collection date. Oldest first by default, so the
 * longest-waiting tube is on top.
 */
final class ListLabSamples
{
    public function __construct(
        private readonly CurrentBranch $currentBranch,
        private readonly InvoiceDirectory $invoices,
        private readonly PatientDirectory $patients,
    ) {}

    /**
     * @return LengthAwarePaginator<int, LabSampleRow>
     */
    public function get(Request $request): LengthAwarePaginator
    {
        $baseQuery = LabSample::query()
            ->whereHas('order', fn (Builder $query) => $query->where('branch_id', $this->currentBranch->id()))
            ->with([
                'order',
                'tests' => fn ($query) => $query->where('status', LabTestStatus::Active),
                'tests.part',
                'tests.billingItem',
                'department',
                'sampleType',
                'container',
                'collectionTime',
                'collector',
            ]);

        $samples = QueryBuilder::for($baseQuery, $request)
            ->allowedFilters(
                AllowedFilter::exact('status'),
                AllowedFilter::exact('lab_no')->delimiter(''),
                AllowedFilter::exact('department_id'),
                AllowedFilter::callback('invoice_no', fn (Builder $query, string $invoiceNo) => $query
                    ->whereHas('order', fn (Builder $query) => $query->where('billing_id', $this->invoices->idForInvoiceNo(trim($invoiceNo)))))
                    ->delimiter(''),
                AllowedFilter::callback('urgent', fn (Builder $query, mixed $urgent) => filter_var($urgent, FILTER_VALIDATE_BOOL)
                    ? $query->whereHas('tests', fn (Builder $query) => $query
                        ->where('status', LabTestStatus::Active)
                        ->whereHas('billingItem', fn (Builder $query) => $query->where('delivery_status', DeliveryStatus::Urgent)))
                    : $query),
                AllowedFilter::callback('billed_from', fn (Builder $query, string $date) => $query
                    ->where('created_at', '>=', $this->date('billed_from', $date)->startOfDay())),
                AllowedFilter::callback('billed_to', fn (Builder $query, string $date) => $query
                    ->where('created_at', '<=', $this->date('billed_to', $date)->endOfDay())),
                AllowedFilter::callback('collected_from', fn (Builder $query, string $date) => $query
                    ->where('collected_at', '>=', $this->date('collected_from', $date)->startOfDay())),
                AllowedFilter::callback('collected_to', fn (Builder $query, string $date) => $query
                    ->where('collected_at', '<=', $this->date('collected_to', $date)->endOfDay())),
            )
            ->allowedSorts('created_at', 'collected_at', 'lab_no')
            ->defaultSort('created_at', 'id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100))
            ->withQueryString();

        $orders = $samples->getCollection()->pluck('order');
        $invoices = $this->invoices->summaries($orders->pluck('billing_id')->unique()->values()->all());
        $patients = $this->patients->summaries($orders->pluck('patient_master_id')->unique()->values()->all());

        return $samples->through(fn (LabSample $sample): LabSampleRow => new LabSampleRow(
            $sample,
            $invoices[$sample->order->billing_id] ?? null,
            $patients[$sample->order->patient_master_id] ?? null,
            $sample->tests->contains(fn ($test): bool => $test->billingItem->delivery_status === DeliveryStatus::Urgent),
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
