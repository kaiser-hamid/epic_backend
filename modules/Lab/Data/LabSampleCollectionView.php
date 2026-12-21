<?php

namespace Modules\Lab\Data;

use Illuminate\Database\Eloquent\Collection;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;

/**
 * A bill's Sample Collection screen: its patient and bill header, and its samples (cancelled ones left out) with
 * their exams, by collection sequence (first draw first). `urgentItemIds` are the bill lines billed for urgent
 * delivery, `printCounts` how often each sample's label was printed and `labelCommands` the printer commands of the
 * labels just printed (Collect, Label), both keyed by sample id.
 */
final readonly class LabSampleCollectionView
{
    /**
     * @param  Collection<int, LabSample>  $samples
     * @param  list<int>  $urgentItemIds
     * @param  array<int, int>  $printCounts
     * @param  array<int, string>  $labelCommands
     */
    public function __construct(
        public LabOrder $order,
        public InvoiceSummary $invoice,
        public ?PatientSummary $patient,
        public Collection $samples,
        public array $urgentItemIds,
        public array $printCounts,
        public array $labelCommands = [],
    ) {}
}
