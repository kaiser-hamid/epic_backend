<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Whether a bill's urgent exam lines match its urgent delivery item (brief §6, Q11 answered 2026-12-05): a bill
 * carries at most one, and its number of urgent lines must fall within the item's range (DC050 exactly 1, DC100
 * exactly 2, DC150 3 or more). No urgent line without an item, and no item without an urgent line.
 */
final class UrgentDeliveryRule
{
    /**
     * @param  list<array{item: TestItem, status: DeliveryStatus|null}>  $lines
     * @return string|null why the bill does not match, or null when it does
     */
    public function mismatch(array $lines): ?string
    {
        $urgentItems = array_values(array_filter(
            array_column($lines, 'item'),
            fn (TestItem $item): bool => $item->kind === TestItemKind::UrgentDelivery,
        ));
        $urgentLines = count(array_filter($lines, fn (array $line): bool => $line['status'] === DeliveryStatus::Urgent));

        if (count($urgentItems) > 1) {
            return 'A bill can carry only one urgent delivery item.';
        }

        $urgentItem = $urgentItems[0] ?? null;

        if ($urgentItem === null) {
            return $urgentLines === 0
                ? null
                : sprintf('The bill has %s marked urgent but no urgent delivery item.', $this->tests($urgentLines));
        }

        $min = max(1, $urgentItem->urgent_min_lines ?? 1);
        $max = $urgentItem->urgent_max_lines;

        if ($urgentLines >= $min && ($max === null || $urgentLines <= $max)) {
            return null;
        }

        return sprintf(
            '%s is for %s, but the bill has %s marked urgent.',
            $urgentItem->code,
            $this->range($min, $max),
            $this->tests($urgentLines),
        );
    }

    private function range(int $min, ?int $max): string
    {
        return match (true) {
            $max === null => "{$min} or more urgent tests",
            $min === $max => sprintf('exactly %s urgent', $this->tests($min)),
            default => "{$min} to {$max} urgent tests",
        };
    }

    private function tests(int $count): string
    {
        return $count === 1 ? '1 test' : "{$count} tests";
    }
}
