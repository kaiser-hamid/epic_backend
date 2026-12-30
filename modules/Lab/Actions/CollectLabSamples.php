<?php

namespace Modules\Lab\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Lab\Data\CollectLabSamplesData;
use Modules\Lab\Data\LabSampleCollectionView;
use Modules\Lab\Enums\LabAuditAction;
use Modules\Lab\Enums\LabOrderStatus;
use Modules\Lab\Enums\LabPrintDocumentType;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Exceptions\LabOrderCancelled;
use Modules\Lab\Exceptions\LabSampleNotInOrder;
use Modules\Lab\Exceptions\LabSampleNotPending;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Queries\ShowLabSampleCollection;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Collect: the ticked pending tubes of a bill become collected (some now, the later collection times' later), each
 * with its first label print logged; the screen comes back with their printer commands, in the order ticked. A tube
 * keeps the key of the Collect press that collected it: the same press resubmitted gets its tubes back without a
 * second print, while a tube collected by another press is refused. Collect never asks for a reprint reason: a label
 * already printed before its tube was collected is logged as a reprint with a fixed one.
 */
final class CollectLabSamples
{
    private const string REPRINT_REASON = 'Printed again at collection';

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PrintLogger $printLogger,
        private readonly ShowLabSampleCollection $showLabSampleCollection,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws LabOrderCancelled
     * @throws LabSampleNotInOrder
     * @throws LabSampleNotPending
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, LabOrder $order, CollectLabSamplesData $data): LabSampleCollectionView
    {
        $this->idempotency->once(
            'lab.sample.collect',
            $actor->id,
            $data->idempotencyKey,
            ['lab_order_id' => $order->id, 'sample_ids' => $data->sampleIds],
            fn () => $this->collect($actor, $order, $data),
        );

        return $this->showLabSampleCollection->get($order->refresh(), $data->sampleIds);
    }

    /**
     * @throws LabOrderCancelled
     * @throws LabSampleNotInOrder
     * @throws LabSampleNotPending
     */
    private function collect(User $actor, LabOrder $order, CollectLabSamplesData $data): void
    {
        DB::transaction(function () use ($actor, $order, $data): void {
            $order = LabOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status === LabOrderStatus::Cancelled) {
                throw new LabOrderCancelled;
            }

            $samples = $order->samples()->whereKey($data->sampleIds)->lockForUpdate()->get()->keyBy('id');

            if ($samples->count() !== count($data->sampleIds)) {
                throw new LabSampleNotInOrder;
            }

            foreach ($data->sampleIds as $sampleId) {
                $sample = $samples[$sampleId];

                if ($sample->collection_key === $data->idempotencyKey) {
                    continue;
                }

                if ($sample->status !== LabSampleStatus::NotCollected) {
                    throw new LabSampleNotPending($sample->lab_no);
                }

                $sample->update([
                    'status' => LabSampleStatus::Collected,
                    'collected_at' => now(),
                    'collected_by' => $actor->id,
                    'collection_key' => $data->idempotencyKey,
                ]);
                $this->auditLogger->record(LabAuditAction::SamplesCollected, $sample, ['status' => LabSampleStatus::NotCollected->value], [
                    ...$sample->only(['lab_no', 'status', 'collected_at']),
                    'billing_id' => $order->billing_id,
                ], $actor);
                $this->printLogger->record(LabPrintDocumentType::SampleLabel, $sample, $actor, self::REPRINT_REASON);
            }
        });
    }
}
