<?php

namespace Modules\Lab\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;

/**
 * A sample (LAB No) and the exams in it. `tube` is null when the patient brings the sample; `sequence` is its
 * collection sequence (1 = the first draw). `exam` is the billed exam; for a panel's chunk (`is_chunk`) `part` is the
 * exam collected in this sample, else the two are the same; `part` carries what the phlebotomist is shown
 * (`min_collection_volume`, `collection_instructions`). `delivery_at` is the exam's own delivery
 * time on the bill, null when it has none (the bill's time applies). `split_from_lab_no` is the sample a Split took it
 * off.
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
            'tube' => $this->tube === null ? null : [
                'id' => $this->tube->id, 'code' => $this->tube->code, 'name' => $this->tube->name,
            ],
            'sequence' => $this->sequence,
            'own_tube' => $this->own_tube,
            'split_from_lab_no' => $this->whenLoaded('splitFrom', fn (): ?string => $this->splitFrom?->lab_no),
            'created_at' => $this->created_at->toIso8601String(),
            'collected_at' => $this->collected_at?->toIso8601String(),
            'collected_by' => $this->collector === null ? null : ['id' => $this->collector->id, 'name' => $this->collector->name],
            'tests' => $this->tests->map(fn (LabTest $test): array => [
                'id' => $test->id,
                'billing_item_id' => $test->billing_item_id,
                'exam' => ['id' => $test->billedTestItem->id, 'code' => $test->billedTestItem->code, 'name' => $test->billedTestItem->name, 'short_name' => $test->billedTestItem->short_name],
                'part' => [
                    'id' => $test->part->id,
                    'code' => $test->part->code,
                    'name' => $test->part->name,
                    'short_name' => $test->part->short_name,
                    'min_collection_volume' => $test->part->min_collection_volume,
                    'collection_instructions' => $test->part->collection_instructions,
                ],
                'delivery_at' => $test->billingItem->delivery_at?->toIso8601String(),
                'is_chunk' => $test->test_item_id !== $test->part_item_id,
            ])->values()->all(),
        ];
    }
}
