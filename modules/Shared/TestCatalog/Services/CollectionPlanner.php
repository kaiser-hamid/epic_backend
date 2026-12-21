<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\TestCatalog\Data\CollectionPlan;
use Modules\Shared\TestCatalog\Data\PlannedCollection;
use Modules\Shared\TestCatalog\Data\PlannedTube;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;

/**
 * How a bill's exams are collected, from their Additional Settings (`docs/exam-setup/README.md` §16). Billing counts
 * its needles and containers (`CollectionItemsResolver`) and Lab labels its tubes, from the same plan.
 *
 * A panel (an exam with sample collections, e.g. GTT) is collected as its sample collections, each at its own
 * collection time; any other exam as itself, at its own collection time (null = the first draw). Then:
 *
 * - Needles: one for each collection time at which a `shared` exam is drawn, plus one for each `separate` exam.
 * - Tubes: exams with the same collection time, department, container and sample type share one, unless collected
 *   individually (the exam's flag, the sample collection's own tube, or the panel's flag). An exam with no container
 *   set up gets a tube of its own, which bills nothing.
 * - A panel's `separate` needle and own-tube flag apply to each of its sample collections that is drawn with a needle
 *   or put in a tube.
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
        Collection::make(array_column($lines, 'item'))->loadMissing('collections.part');

        $needleTimes = [];
        $separateNeedles = 0;
        $tubes = [];
        $sharedTubes = [];

        foreach ($lines as $lineIndex => ['item' => $item, 'quantity' => $quantity]) {
            if ($item->kind !== TestItemKind::Exam) {
                continue;
            }

            foreach ($this->collections($item) as [$part, $collectionTimeId, $ownTube, $needle]) {
                if ($needle === NeedleRequirement::Shared) {
                    $needleTimes[$collectionTimeId ?? 0] = true;
                } elseif ($needle === NeedleRequirement::Separate) {
                    $separateNeedles += $quantity;
                }

                $collection = new PlannedCollection($lineIndex, $item, $part);
                $tube = [
                    'containerItemId' => $part->container_item_id,
                    'departmentId' => $part->department_id,
                    'sampleTypeId' => $part->sample_type_id,
                    'collectionTimeId' => $collectionTimeId,
                ];

                if ($ownTube || $part->container_item_id === null) {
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

        return new CollectionPlan(
            count($needleTimes) + $separateNeedles,
            array_map(fn (array $tube): PlannedTube => new PlannedTube(...$tube), $tubes),
        );
    }

    /**
     * What an exam is collected as: [exam collected, collection time id, own tube, needle] each.
     *
     * @return list<array{0: TestItem, 1: int|null, 2: bool, 3: NeedleRequirement}>
     */
    private function collections(TestItem $item): array
    {
        if ($item->collections->isEmpty()) {
            return [[$item, $item->collection_time_id, $item->collect_individually, $item->needle]];
        }

        return $item->collections
            ->map(fn (TestItemCollection $collection): array => [
                $collection->part,
                $collection->collection_time_id,
                $collection->own_tube || $collection->part->collect_individually || $item->collect_individually,
                $item->needle === NeedleRequirement::Separate && $collection->part->needle !== NeedleRequirement::None
                    ? NeedleRequirement::Separate
                    : $collection->part->needle,
            ])
            ->values()
            ->all();
    }
}
