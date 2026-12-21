<?php

namespace Modules\Lab\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Lab\Data\LabSampleCollectionView;
use Modules\Lab\Data\SplitLabSampleData;
use Modules\Lab\Enums\LabAuditAction;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Exceptions\LabNumbersExhausted;
use Modules\Lab\Exceptions\LabSampleNotPending;
use Modules\Lab\Exceptions\LabSplitLeavesNoTest;
use Modules\Lab\Exceptions\LabTestNotInSample;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Lab\Queries\ShowLabSampleCollection;
use Modules\Lab\Services\LabNumber;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Auth\Models\User;

/**
 * Split: some exams of a pending tube move onto a new tube with its own LAB No (same department, container, sample
 * type and collection time), e.g. when one exam needs its own sample. At least one exam stays; the bill does not
 * change.
 */
final class SplitLabSample
{
    public function __construct(
        private readonly LabNumber $labNumber,
        private readonly AuditLogger $auditLogger,
        private readonly ShowLabSampleCollection $showLabSampleCollection,
    ) {}

    /**
     * @throws LabSampleNotPending
     * @throws LabTestNotInSample
     * @throws LabSplitLeavesNoTest
     * @throws LabNumbersExhausted
     */
    public function handle(User $actor, LabSample $sample, SplitLabSampleData $data): LabSampleCollectionView
    {
        $sample = DB::transaction(function () use ($actor, $sample, $data): LabSample {
            $sample = LabSample::query()->lockForUpdate()->findOrFail($sample->id);

            if ($sample->status !== LabSampleStatus::Pending) {
                throw new LabSampleNotPending($sample->lab_no);
            }

            $active = $sample->tests()->where('status', LabTestStatus::Active)->get();
            $moving = $active->whereIn('id', $data->testIds);

            if ($moving->count() !== count($data->testIds)) {
                throw new LabTestNotInSample;
            }

            if ($moving->count() === $active->count()) {
                throw new LabSplitLeavesNoTest;
            }

            $split = LabSample::create([
                ...$sample->only(['lab_order_id', 'department_id', 'sample_type_id', 'container_item_id', 'collection_time_id']),
                'lab_no' => $this->labNumber->next(now()),
                'own_tube' => true,
                'split_from_id' => $sample->id,
                'status' => LabSampleStatus::Pending,
            ]);
            LabTest::query()->whereKey($moving->modelKeys())->update(['lab_sample_id' => $split->id]);

            $this->auditLogger->record(LabAuditAction::SampleSplit, $split, newValues: [
                'lab_no' => $split->lab_no,
                'split_from' => $sample->lab_no,
                'test_ids' => $moving->modelKeys(),
            ], actor: $actor);

            return $sample;
        });

        return $this->showLabSampleCollection->get($sample->order);
    }
}
