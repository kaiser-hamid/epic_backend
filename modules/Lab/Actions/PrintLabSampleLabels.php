<?php

namespace Modules\Lab\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Lab\Data\LabSampleCollectionView;
use Modules\Lab\Data\PrintLabSampleLabelsData;
use Modules\Lab\Enums\LabPrintDocumentType;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Exceptions\LabSampleNotCollected;
use Modules\Lab\Exceptions\LabSampleNotInOrder;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Queries\ShowLabSampleCollection;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Exceptions\ReprintReasonRequired;

/**
 * Label / Label (All): logs each tube's label print, a reprint only with a reason, and returns the printer commands in
 * the order asked. Only collected tubes have a label to print, all or none: Collect prints the first one. A cancelled
 * tube is no longer on the bill.
 */
final class PrintLabSampleLabels
{
    public function __construct(
        private readonly PrintLogger $printLogger,
        private readonly ShowLabSampleCollection $showLabSampleCollection,
    ) {}

    /**
     * @throws LabSampleNotInOrder
     * @throws LabSampleNotCollected
     * @throws ReprintReasonRequired
     */
    public function handle(User $actor, LabOrder $order, PrintLabSampleLabelsData $data): LabSampleCollectionView
    {
        DB::transaction(function () use ($actor, $order, $data): void {
            $samples = $order->samples()
                ->whereKey($data->sampleIds)
                ->where('status', '!=', LabSampleStatus::Cancelled)
                ->get()
                ->keyBy('id');

            if ($samples->count() !== count($data->sampleIds)) {
                throw new LabSampleNotInOrder;
            }

            foreach ($data->sampleIds as $sampleId) {
                $sample = $samples[$sampleId];

                if ($sample->status !== LabSampleStatus::Collected) {
                    throw new LabSampleNotCollected($sample->lab_no);
                }

                $this->printLogger->record(LabPrintDocumentType::SampleLabel, $sample, $actor, $data->reprintReason);
            }
        });

        return $this->showLabSampleCollection->get($order, $data->sampleIds);
    }
}
