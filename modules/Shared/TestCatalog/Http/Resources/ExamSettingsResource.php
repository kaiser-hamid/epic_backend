<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;
use Modules\Shared\TestCatalog\Models\TestItemServiceItem;

/**
 * An exam's Additional Settings, one key per tab (`sample_report`, `vacuette`, `collections`), plus:
 *
 * - `is_panel`: the exam is a group of exams (legacy Panel Item): its active sample collections list other exams,
 *   and it is collected as those, its own tube and sample type unused.
 * - `vacuette.service_items` and `collections`: every row, inactive ones included; only active ones count. A
 *   collection's `part.tubes` are the names of the active tubes that exam lists.
 * - `counts`: sample collections and labels (one per LAB No) and collection times (sequences drawn at) of one order.
 * - `preview`: the needles (for an adult) and tubes one order of it adds by itself on a bill (a bill shares them with
 *   its other exams).
 *
 * @mixin ExamSettingsView
 */
final class ExamSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $exam = $this->exam;

        return [
            'id' => $exam->id,
            'code' => $exam->code,
            'name' => $exam->name,
            'short_name' => $exam->short_name,
            'department' => ['id' => $exam->department->id, 'name' => $exam->department->name],
            'is_active' => $exam->is_active,
            'is_panel' => $exam->isPanel(),
            'sample_report' => [
                'sample_type' => $exam->sampleType === null ? null : SampleTypeResource::make($exam->sampleType),
                'report_type' => $exam->report_type->value,
                'report_group' => $exam->reportGroup === null ? null : ReportGroupResource::make($exam->reportGroup),
                'min_collection_volume' => $exam->min_collection_volume,
                'collection_instructions' => $exam->collection_instructions,
            ],
            'vacuette' => [
                'collect_individually' => $exam->collect_individually,
                'collect_needle_individually' => $exam->collect_needle_individually,
                'collection_times' => $exam->collection_times,
                'service_items' => $exam->serviceItems->map(fn (TestItemServiceItem $row): array => [
                    'item' => ServiceItemOptionResource::make($row->item),
                    'is_active' => $row->is_active,
                ])->values()->all(),
            ],
            'collections' => $exam->collections->map(fn (TestItemCollection $collection): array => [
                'part' => [
                    'id' => $collection->part->id,
                    'code' => $collection->part->code,
                    'name' => $collection->part->name,
                    'is_active' => $collection->part->is_active,
                    'sample_type' => $collection->part->sampleType?->name,
                    'tubes' => $collection->part->activeServiceItems
                        ->map(fn (TestItemServiceItem $row): TestItem => $row->item)
                        ->where('consumable_type', ConsumableType::Tube)
                        ->pluck('name')
                        ->values()
                        ->all(),
                ],
                'sequence' => $collection->sequence,
                'own_tube' => $collection->own_tube,
                'is_active' => $collection->is_active,
            ])->values()->all(),
            'counts' => [
                'sample_collections' => $this->sampleCollectionCount,
                'labels' => $this->labelCount,
                'collection_times' => $this->collectionTimeCount,
            ],
            'preview' => [
                'needles' => $this->previewLines($this->previewNeedles),
                'tubes' => $this->previewLines($this->previewTubes),
            ],
        ];
    }

    /**
     * @param  list<array{item: TestItem, quantity: int}>  $lines
     * @return list<array{id: int, code: string, name: string, quantity: int}>
     */
    private function previewLines(array $lines): array
    {
        return array_map(fn (array $line): array => [
            'id' => $line['item']->id,
            'code' => $line['item']->code,
            'name' => $line['item']->name,
            'quantity' => $line['quantity'],
        ], $lines);
    }
}
