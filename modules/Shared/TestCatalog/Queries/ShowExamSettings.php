<?php

namespace Modules\Shared\TestCatalog\Queries;

use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;
use Modules\Shared\TestCatalog\Services\CollectionPlanner;

/**
 * An exam's Additional Settings (Diagnostic System > Configuration > Exams): every tab, and what one order of it
 * takes by itself, from the same plan billing and Lab use (`CollectionPlanner`). A panel counts one sample collection
 * and one label per part, and its distinct collection times; any other exam one of each.
 */
final class ShowExamSettings
{
    public function __construct(private readonly CollectionPlanner $planner) {}

    /**
     * @throws TestItemNotExam
     */
    public function get(TestItem $exam): ExamSettingsView
    {
        if ($exam->kind !== TestItemKind::Exam) {
            throw new TestItemNotExam;
        }

        $exam->load([
            'department',
            'sampleType',
            'collectionTime',
            'reportGroup',
            'container',
            'collections.part.sampleType',
            'collections.part.container',
            'collections.collectionTime',
        ]);

        $plan = $this->planner->plan([['item' => $exam, 'quantity' => 1]]);
        $containers = TestItem::query()->findMany(array_keys($plan->containerQuantities()))->keyBy('id');
        $previewContainers = [];

        foreach ($plan->containerQuantities() as $containerId => $quantity) {
            $previewContainers[] = ['item' => $containers->get($containerId) ?? $exam, 'quantity' => $quantity];
        }

        $chunks = $exam->isPanel() ? $exam->collections->count() : 1;
        $collectionTimes = $exam->isPanel()
            ? $exam->collections->map(fn (TestItemCollection $collection): int => $collection->collection_time_id ?? 0)->unique()->count()
            : 1;

        return new ExamSettingsView($exam, $chunks, $chunks, $collectionTimes, $plan->needles, $previewContainers);
    }
}
