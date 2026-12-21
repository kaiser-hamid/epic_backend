<?php

namespace Modules\Lab\Data;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;

/**
 * A bill's Sample Collection screen: its patient and bill header, and its tubes (cancelled ones left out) with their
 * exams, first draw first, then by collection time. `urgentItemIds` are the bill lines billed for urgent delivery,
 * `printCounts` how often each tube's label was printed, `dueAt` when a later tube is due (the first draw's collection
 * plus its collection time's minutes; a guide only, null until the first draw is collected) and `labelCommands` the
 * printer commands of the labels just printed (Collect, Label), all keyed by tube id.
 */
final readonly class LabSampleCollectionView
{
    /**
     * @param  Collection<int, LabSample>  $samples
     * @param  list<int>  $urgentItemIds
     * @param  array<int, int>  $printCounts
     * @param  array<int, CarbonImmutable|null>  $dueAt
     * @param  array<int, string>  $labelCommands
     */
    public function __construct(
        public LabOrder $order,
        public InvoiceSummary $invoice,
        public ?PatientSummary $patient,
        public Collection $samples,
        public array $urgentItemIds,
        public array $printCounts,
        public array $dueAt,
        public array $labelCommands = [],
    ) {}
}
