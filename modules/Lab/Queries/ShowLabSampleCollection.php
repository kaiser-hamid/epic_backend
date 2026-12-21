<?php

namespace Modules\Lab\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Modules\Lab\Data\FindSampleCollectionData;
use Modules\Lab\Data\LabSampleCollectionView;
use Modules\Lab\Enums\LabPrintDocumentType;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Exceptions\LabOrderNotFound;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Services\LabSampleLabelCommands;
use Modules\Shared\Billing\Contracts\InvoiceDirectory;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Patient\Contracts\PatientDirectory;
use Modules\Shared\Printing\Contracts\PrintLogger;

/**
 * A bill's Sample Collection screen, found by a scanned or typed invoice number or LAB No in the session's branch.
 */
final class ShowLabSampleCollection
{
    public function __construct(
        private readonly InvoiceDirectory $invoices,
        private readonly PatientDirectory $patients,
        private readonly PrintLogger $printLogger,
        private readonly LabSampleLabelCommands $labelCommands,
        private readonly CurrentBranch $currentBranch,
    ) {}

    /**
     * @throws LabOrderNotFound
     */
    public function find(FindSampleCollectionData $data): LabSampleCollectionView
    {
        $labNo = trim((string) $data->labNo);
        $order = $labNo !== ''
            ? LabOrder::query()->whereHas('samples', fn ($query) => $query->where('lab_no', $labNo))->first()
            : LabOrder::query()->where('billing_id', $this->invoices->idForInvoiceNo(trim((string) $data->invoiceNo)))->first();

        if ($order === null || $order->branch_id !== $this->currentBranch->id()) {
            throw new LabOrderNotFound;
        }

        return $this->get($order);
    }

    /**
     * @param  list<int>  $labelSampleIds  tubes whose label was just printed, in print order: their commands are sent
     */
    public function get(LabOrder $order, array $labelSampleIds = []): LabSampleCollectionView
    {
        $order->load([
            'samples' => fn ($query) => $query->where('status', '!=', LabSampleStatus::Cancelled),
            'samples.tests' => fn ($query) => $query->where('status', LabTestStatus::Active),
            'samples.tests.billedTestItem',
            'samples.tests.part',
            'samples.department',
            'samples.sampleType',
            'samples.container',
            'samples.collectionTime',
            'samples.splitFrom',
            'samples.collector',
        ]);
        $invoice = $this->invoices->summaries([$order->billing_id])[$order->billing_id];
        $patient = $this->patients->summaries([$order->patient_master_id])[$order->patient_master_id] ?? null;
        $samples = $order->samples
            ->sortBy([
                fn (LabSample $a, LabSample $b): int => ($a->collectionTime->sort_order ?? -1) <=> ($b->collectionTime->sort_order ?? -1),
                fn (LabSample $a, LabSample $b): int => $a->id <=> $b->id,
            ])
            ->values();
        $printed = $samples->only($labelSampleIds);

        return new LabSampleCollectionView(
            order: $order,
            invoice: $invoice,
            patient: $patient,
            samples: $samples,
            urgentItemIds: BillingItem::query()
                ->where('billing_id', $order->billing_id)
                ->where('delivery_status', DeliveryStatus::Urgent)
                ->pluck('id')
                ->all(),
            printCounts: $samples->mapWithKeys(fn (LabSample $sample): array => [
                $sample->id => $this->printLogger->printCount(LabPrintDocumentType::SampleLabel, $sample),
            ])->all(),
            dueAt: $this->dueAt($samples),
            labelCommands: array_replace(
                array_fill_keys($labelSampleIds, ''),
                $this->labelCommands->for($invoice, $patient, $printed),
            ),
        );
    }

    /**
     * @param  Collection<int, LabSample>  $samples
     * @return array<int, CarbonImmutable|null>
     */
    private function dueAt(Collection $samples): array
    {
        $firstDraw = $samples
            ->filter(fn (LabSample $sample): bool => $sample->collection_time_id === null && $sample->collected_at !== null)
            ->min('collected_at');

        return $samples->mapWithKeys(fn (LabSample $sample): array => [
            $sample->id => $firstDraw === null || $sample->collectionTime?->minutes_after === null
                ? null
                : $firstDraw->toImmutable()->addMinutes($sample->collectionTime->minutes_after),
        ])->all();
    }
}
