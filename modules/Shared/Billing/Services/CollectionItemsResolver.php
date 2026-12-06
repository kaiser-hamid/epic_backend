<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * The needles and containers a bill adds for its exams, from each exam's collection settings (lab visit,
 * 2026-12-06; `docs/exam-setup/README.md` §16). Each exam line counts once per unit of its quantity.
 *
 * - Needles: one for all the `shared` exams on the bill, plus `collection_count` for each `separate` exam, plus one
 *   for each extra draw of a `shared` exam (a timed test drawn again 2 hours later). An infant under 1 year gets the
 *   butterfly needle (`child_needle`) instead of the normal one.
 * - Containers: exams of the same department with the same container share one, plus one for each extra draw; an
 *   exam collected individually takes `collection_count` of its own. Different departments never share a container,
 *   even of the same type.
 *
 * The result has one entry per item, in the order needle first, then containers as their exams appear. The form adds
 * them with Add Vacuette (`ResolveCollectionItems`); saving checks the bill carries exactly these (`matches`).
 */
final class CollectionItemsResolver
{
    /**
     * @param  list<array{item: TestItem, quantity: int}>  $lines  the bill's lines, in bill order
     * @return list<array{item: TestItem, quantity: int}> the items to add, `department` loaded
     *
     * @throws CollectionItemMissing
     */
    public function resolve(array $lines, bool $forInfant): array
    {
        $needles = 0;
        $hasSharedNeedle = false;
        $containers = [];
        $sharedContainers = [];

        foreach ($lines as ['item' => $item, 'quantity' => $quantity]) {
            if ($item->kind !== TestItemKind::Exam) {
                continue;
            }

            $extraDraws = ($item->collection_count - 1) * $quantity;

            $needles += match ($item->needle) {
                NeedleRequirement::None => 0,
                NeedleRequirement::Shared => $extraDraws,
                NeedleRequirement::Separate => $item->collection_count * $quantity,
            };
            $hasSharedNeedle = $hasSharedNeedle || $item->needle === NeedleRequirement::Shared;

            if ($item->container_item_id === null) {
                continue;
            }

            $containerId = $item->container_item_id;
            $containers[$containerId] ??= 0;

            if ($item->collect_individually) {
                $containers[$containerId] += $item->collection_count * $quantity;

                continue;
            }

            $groupKey = "{$item->department_id}:{$containerId}";
            $containers[$containerId] += (isset($sharedContainers[$groupKey]) ? 0 : 1) + $extraDraws;
            $sharedContainers[$groupKey] = true;
        }

        $needles += $hasSharedNeedle ? 1 : 0;
        $items = [];

        if ($needles > 0) {
            $items[] = ['item' => $this->needle($forInfant), 'quantity' => $needles];
        }

        return [...$items, ...$this->containers($containers)];
    }

    /**
     * Whether the needle and container lines among `$lines` are exactly the ones its other lines need (same items,
     * same quantities), in any order.
     *
     * @param  list<array{item: TestItem, quantity: int}>  $lines  the bill's lines, needles and containers included
     *
     * @throws CollectionItemMissing
     */
    public function matches(array $lines, bool $forInfant): bool
    {
        $billed = [];

        foreach ($lines as ['item' => $item, 'quantity' => $quantity]) {
            if ($item->kind === TestItemKind::Consumable) {
                $billed[$item->id] = ($billed[$item->id] ?? 0) + $quantity;
            }
        }

        $needed = [];

        foreach ($this->resolve($lines, $forInfant) as ['item' => $item, 'quantity' => $quantity]) {
            $needed[$item->id] = $quantity;
        }

        ksort($billed);
        ksort($needed);

        return $billed === $needed;
    }

    /**
     * @throws CollectionItemMissing
     */
    private function needle(bool $forInfant): TestItem
    {
        $role = $forInfant ? ConsumableRole::ChildNeedle : ConsumableRole::Needle;

        return TestItem::query()
            ->with('department')
            ->where('kind', TestItemKind::Consumable)
            ->where('consumable_role', $role)
            ->where('is_active', true)
            ->first()
            ?? throw new CollectionItemMissing("No active {$role->label()} item is set up in the catalog.");
    }

    /**
     * @param  array<int, int>  $quantities  container item id => quantity, in bill order
     * @return list<array{item: TestItem, quantity: int}>
     *
     * @throws CollectionItemMissing
     */
    private function containers(array $quantities): array
    {
        if ($quantities === []) {
            return [];
        }

        $catalog = TestItem::query()
            ->with('department')
            ->where('kind', TestItemKind::Consumable)
            ->where('is_active', true)
            ->findMany(array_keys($quantities))
            ->keyBy('id');

        $items = [];

        foreach ($quantities as $id => $quantity) {
            $items[] = [
                'item' => $catalog->get($id) ?? throw new CollectionItemMissing('An exam on this bill uses a container that is no longer active in the catalog.'),
                'quantity' => $quantity,
            ];
        }

        return $items;
    }
}
