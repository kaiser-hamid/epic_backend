<?php

namespace Modules\Shared\TestCatalog\Queries;

use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Data\PlannedTube;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\CollectionPlanner;

/**
 * An exam's Additional Settings (Diagnostic System > Configuration > Exams): every tab, and what one order of it
 * takes by itself, from the same plan billing and Lab use (`CollectionPlanner`): one sample collection and one label
 * per LAB No, the sequences it is drawn at, and the needles (for an adult) and tubes it adds.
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
            'reportGroup',
            'serviceItems.item',
            'activeServiceItems.item',
            'collections.part.sampleType',
            'collections.part.activeServiceItems.item',
            'activeCollections.part.activeServiceItems.item',
        ]);

        $plan = $this->planner->plan([['item' => $exam, 'quantity' => 1]]);
        $samples = count($plan->tubes);
        $sequences = count(array_unique(array_map(fn (PlannedTube $tube): int => $tube->sequence, $plan->tubes)));

        return new ExamSettingsView(
            $exam,
            $samples,
            $samples,
            $sequences,
            $this->lines($plan->needleQuantities(false)),
            $this->lines($plan->tubeQuantities()),
        );
    }

    /**
     * @param  array<int, int>  $quantities  item id => quantity
     * @return list<array{item: TestItem, quantity: int}>
     */
    private function lines(array $quantities): array
    {
        $items = TestItem::query()->findMany(array_keys($quantities))->keyBy('id');
        $lines = [];

        foreach ($quantities as $id => $quantity) {
            $item = $items->get($id);

            if ($item !== null) {
                $lines[] = ['item' => $item, 'quantity' => $quantity];
            }
        }

        return $lines;
    }
}
