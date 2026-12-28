<?php

namespace Modules\Lab\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Lab\Data\LabSampleCollectionView;
use Modules\Lab\Data\SplitLabSamplesData;
use Modules\Lab\Enums\LabAuditAction;
use Modules\Lab\Enums\LabOrderStatus;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Exceptions\LabNumbersExhausted;
use Modules\Lab\Exceptions\LabOrderCancelled;
use Modules\Lab\Exceptions\LabSampleNotPending;
use Modules\Lab\Exceptions\LabSplitLeavesNoTest;
use Modules\Lab\Exceptions\LabTestNotInOrder;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Lab\Queries\ShowLabSampleCollection;
use Modules\Lab\Services\LabNumber;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Auth\Models\User;

/**
 * Split: the chosen exams of a bill's pending samples are pulled away, those of one sample together onto one new
 * sample with its own LAB No (same department, tube, sample type and collection sequence); the rest keep theirs. A
 * sample whose exams are all chosen is left as it is, so a resubmitted Split changes nothing. All or none; the bill
 * does not change.
 */
final class SplitLabSamples
{
    public function __construct(
        private readonly LabNumber $labNumber,
        private readonly AuditLogger $auditLogger,
        private readonly ShowLabSampleCollection $showLabSampleCollection,
    ) {}

    /**
     * @throws LabOrderCancelled
     * @throws LabTestNotInOrder
     * @throws LabSampleNotPending
     * @throws LabSplitLeavesNoTest
     * @throws LabNumbersExhausted
     */
    public function handle(User $actor, LabOrder $order, SplitLabSamplesData $data): LabSampleCollectionView
    {
        DB::transaction(function () use ($actor, $order, $data): void {
            $order = LabOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status === LabOrderStatus::Cancelled) {
                throw new LabOrderCancelled;
            }

            $active = $order->tests()->where('status', LabTestStatus::Active)->get();
            $chosen = $active->whereIn('id', $data->testIds);

            if ($chosen->count() !== count($data->testIds)) {
                throw new LabTestNotInOrder;
            }

            $samples = $order->samples()->whereKey($chosen->pluck('lab_sample_id')->unique()->all())->lockForUpdate()->get();
            $hasSplit = false;

            foreach ($samples as $sample) {
                if ($sample->status !== LabSampleStatus::NotCollected) {
                    throw new LabSampleNotPending($sample->lab_no);
                }

                $moving = $chosen->where('lab_sample_id', $sample->id);

                if ($moving->count() === $active->where('lab_sample_id', $sample->id)->count()) {
                    continue;
                }

                $this->split($actor, $sample, $moving);
                $hasSplit = true;
            }

            if (! $hasSplit) {
                throw new LabSplitLeavesNoTest;
            }
        });

        return $this->showLabSampleCollection->get($order->refresh());
    }

    /**
     * @param  Collection<int, LabTest>  $moving
     *
     * @throws LabNumbersExhausted
     */
    private function split(User $actor, LabSample $sample, Collection $moving): void
    {
        $split = LabSample::create([
            ...$sample->only(['lab_order_id', 'department_id', 'sample_type_id', 'tube_item_id', 'sequence']),
            'lab_no' => $this->labNumber->next(now()),
            'own_tube' => true,
            'split_from_id' => $sample->id,
            'status' => LabSampleStatus::NotCollected,
        ]);
        LabTest::query()->whereKey($moving->modelKeys())->update(['lab_sample_id' => $split->id]);

        $this->auditLogger->record(LabAuditAction::SampleSplit, $split, newValues: [
            'lab_no' => $split->lab_no,
            'split_from' => $sample->lab_no,
            'test_ids' => $moving->modelKeys(),
        ], actor: $actor);
    }
}
