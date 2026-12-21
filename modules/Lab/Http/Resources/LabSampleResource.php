<?php

namespace Modules\Lab\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;

/**
 * A tube (LAB No) and the exams in it. `exam` is the billed exam; for a panel's chunk (`is_chunk`) `part` is the exam
 * collected in this tube, else the two are the same. `split_from_lab_no` is the tube a Split took it off.
 *
 * @mixin LabSample
 */
final class LabSampleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->lab_order_id,
            'lab_no' => $this->lab_no,
            'status' => $this->status->value,
            'department' => ['id' => $this->department->id, 'name' => $this->department->name],
            'sample_type' => $this->sampleType === null ? null : [
                'id' => $this->sampleType->id, 'code' => $this->sampleType->code, 'name' => $this->sampleType->name,
            ],
            'container' => $this->container === null ? null : [
                'id' => $this->container->id, 'code' => $this->container->code, 'name' => $this->container->name,
            ],
            'collection_time' => $this->collectionTime === null ? null : [
                'id' => $this->collectionTime->id,
                'name' => $this->collectionTime->name,
                'minutes_after' => $this->collectionTime->minutes_after,
            ],
            'own_tube' => $this->own_tube,
            'split_from_lab_no' => $this->whenLoaded('splitFrom', fn (): ?string => $this->splitFrom?->lab_no),
            'created_at' => $this->created_at->toIso8601String(),
            'collected_at' => $this->collected_at?->toIso8601String(),
            'collected_by' => $this->collector === null ? null : ['id' => $this->collector->id, 'name' => $this->collector->name],
            'tests' => $this->tests->map(fn (LabTest $test): array => [
                'id' => $test->id,
                'billing_item_id' => $test->billing_item_id,
                'exam' => ['id' => $test->billedTestItem->id, 'code' => $test->billedTestItem->code, 'name' => $test->billedTestItem->name, 'short_name' => $test->billedTestItem->short_name],
                'part' => ['id' => $test->part->id, 'code' => $test->part->code, 'name' => $test->part->name, 'short_name' => $test->part->short_name],
                'is_chunk' => $test->test_item_id !== $test->part_item_id,
            ])->values()->all(),
        ];
    }
}
