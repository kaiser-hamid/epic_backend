<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\TestCatalog\Data\CollectionPlan;
use Modules\Shared\TestCatalog\Data\PlannedCollection;
use Modules\Shared\TestCatalog\Data\PlannedNeedle;
use Modules\Shared\TestCatalog\Data\PlannedTube;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;
use Modules\Shared\TestCatalog\Models\TestItemServiceItem;

/**
 * How a bill's exams are collected, from their Additional Settings (`docs/exam-setup/README.md` §16). Billing counts
 * its needles and tubes (`CollectionItemsResolver`) and Lab labels its samples (one LAB No each), from the same plan.
 *
 * An exam with active sample collections (legacy Extra Exam: a panel such as GTT, or an exam drawn later that lists
 * itself) is collected as those, each at its sequence (legacy SCN); any other exam as itself at each sequence from 1
 * to its number of collection times. As part of a panel, an exam is drawn at the panel row's sequence, whatever its
 * own rows say. Each collected exam takes its active service items (legacy Default Service):
 *
 * - Needles: an exam with an active needle listed is drawn with one; one is shared per sequence, unless the exam
 *   (or its panel) collects its needle individually. The needle billed is the listed one (`PlannedNeedle`).
 * - Tubes: one sample per active tube listed. Exams with the same sequence, department, tube and sample type share
 *   one, unless collected individually (the exam's flag, the sample collection's own tube (SCI), or the panel's flag).
 * - No active tube (the patient brings the sample, e.g. tissue): a LAB No of its own, which bills nothing.
 *
 * Only exam lines are planned. A line's quantity multiplies its own tubes and separate needles only.
 */
final class CollectionPlanner
{
    /**
     * @param  list<array{item: TestItem, quantity: int}>  $lines  the bill's lines, in bill order
     */
    public function plan(array $lines): CollectionPlan
    {
        Collection::make(array_column($lines, 'item'))->loadMissing([
            'activeServiceItems.item',
            'activeCollections.part.activeServiceItems.item',
        ]);

        /** @var array<int, PlannedNeedle> $sharedNeedles */
        $sharedNeedles = [];
        $separateNeedles = [];
        $tubes = [];
        $sharedTubes = [];

        foreach ($lines as $lineIndex => ['item' => $item, 'quantity' => $quantity]) {
            if ($item->kind !== TestItemKind::Exam) {
                continue;
            }

            foreach ($this->collections($item) as [$part, $sequence, $ownTube, $ownNeedle]) {
                [$tubeItemIds, $adultNeedleId, $childNeedleId] = $this->serviceItems($part);

                if ($adultNeedleId !== null || $childNeedleId !== null) {
                    if ($ownNeedle) {
                        array_push($separateNeedles, ...array_fill(0, $quantity, new PlannedNeedle($adultNeedleId, $childNeedleId)));
                    } else {
                        $shared = $sharedNeedles[$sequence] ?? null;
                        $sharedNeedles[$sequence] = new PlannedNeedle(
                            $shared->adultItemId ?? $adultNeedleId,
                            $shared->childItemId ?? $childNeedleId,
                        );
                    }
                }

                $collection = new PlannedCollection($lineIndex, $item, $part);

                foreach ($tubeItemIds === [] ? [null] : $tubeItemIds as $tubeItemId) {
                    $tube = [
                        'tubeItemId' => $tubeItemId,
                        'departmentId' => $part->department_id,
                        'sampleTypeId' => $part->sample_type_id,
                        'sequence' => $sequence,
                    ];

                    if ($ownTube || $tubeItemId === null) {
                        for ($unit = 0; $unit < ($ownTube ? $quantity : 1); $unit++) {
                            $tubes[] = [...$tube, 'ownTube' => true, 'collections' => [$collection]];
                        }

                        continue;
                    }

                    $key = implode(':', $tube);

                    if (isset($sharedTubes[$key])) {
                        $tubes[$sharedTubes[$key]]['collections'][] = $collection;

                        continue;
                    }

                    $sharedTubes[$key] = count($tubes);
                    $tubes[] = [...$tube, 'ownTube' => false, 'collections' => [$collection]];
                }
            }
        }

        return new CollectionPlan(
            [...array_values($sharedNeedles), ...$separateNeedles],
            array_map(fn (array $tube): PlannedTube => new PlannedTube(...$tube), $tubes),
        );
    }

    /**
     * What an exam is collected as: [exam collected, sequence, own tube, own needle] each; nothing when it has no
     * Number of Collection Time.
     *
     * @return list<array{0: TestItem, 1: int, 2: bool, 3: bool}>
     */
    private function collections(TestItem $item): array
    {
        if ($item->collection_times === null) {
            return [];
        }

        if ($item->activeCollections->isEmpty()) {
            return array_map(
                fn (int $sequence): array => [$item, $sequence, $item->collect_individually, $item->collect_needle_individually],
                range(1, max(1, $item->collection_times)),
            );
        }

        return $item->activeCollections
            ->map(fn (TestItemCollection $collection): array => [
                $collection->part,
                $collection->sequence,
                $collection->own_tube || $collection->part->collect_individually || $item->collect_individually,
                $collection->part->collect_needle_individually || $item->collect_needle_individually,
            ])
            ->values()
            ->all();
    }

    /**
     * The exam's active service items: [tube item ids, the listed adult needle, the listed child needle].
     *
     * @return array{0: list<int>, 1: int|null, 2: int|null}
     */
    private function serviceItems(TestItem $exam): array
    {
        $items = $exam->activeServiceItems->map(fn (TestItemServiceItem $row): TestItem => $row->item);
        $needles = $items->where('consumable_type', ConsumableType::Needle);

        return [
            $items->where('consumable_type', ConsumableType::Tube)->pluck('id')->values()->all(),
            $needles->firstWhere('is_child', false)?->id,
            $needles->firstWhere('is_child', true)?->id,
        ];
    }
}
