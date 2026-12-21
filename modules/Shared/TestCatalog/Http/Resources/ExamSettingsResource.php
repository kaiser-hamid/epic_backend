<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\TestItemCollection;

/**
 * An exam's Additional Settings, one key per tab (`sample_report`, `vacuette`, `collections`), plus:
 *
 * - `is_panel`: the exam is made of other exams (legacy Panel Item): it has sample collections, and is collected as
 *   those, its own container, sample type and collection time unused.
 * - `counts`: sample collections, labels (one per sample collection) and collection times of one order.
 * - `preview`: the needles and containers one order of it adds by itself on a bill (a bill shares them with its
 *   other exams).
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
            ],
            'vacuette' => [
                'container' => $exam->container === null ? null : ContainerOptionResource::make($exam->container),
                'collect_individually' => $exam->collect_individually,
                'needle' => $exam->needle->value,
                'collection_time' => $this->collectionTime($exam->collectionTime),
            ],
            'collections' => $exam->collections->map(fn (TestItemCollection $collection): array => [
                'part' => [
                    'id' => $collection->part->id,
                    'code' => $collection->part->code,
                    'name' => $collection->part->name,
                    'is_active' => $collection->part->is_active,
                    'sample_type' => $collection->part->sampleType?->name,
                    'container' => $collection->part->container?->name,
                ],
                'collection_time' => $this->collectionTime($collection->collectionTime),
                'own_tube' => $collection->own_tube,
            ])->values()->all(),
            'counts' => [
                'sample_collections' => $this->sampleCollectionCount,
                'labels' => $this->labelCount,
                'collection_times' => $this->collectionTimeCount,
            ],
            'preview' => [
                'needles' => $this->previewNeedles,
                'containers' => array_map(fn (array $line): array => [
                    'id' => $line['item']->id,
                    'code' => $line['item']->code,
                    'name' => $line['item']->name,
                    'quantity' => $line['quantity'],
                ], $this->previewContainers),
            ],
        ];
    }

    /**
     * @return array{id: int, name: string, minutes_after: int|null}|null
     */
    private function collectionTime(?CollectionTime $collectionTime): ?array
    {
        return $collectionTime === null
            ? null
            : ['id' => $collectionTime->id, 'name' => $collectionTime->name, 'minutes_after' => $collectionTime->minutes_after];
    }
}
