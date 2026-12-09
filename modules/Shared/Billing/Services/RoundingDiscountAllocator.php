<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\TestCatalog\Enums\TestItemKind;

/**
 * Shares the cut-off from flooring a bill's payable to 10 taka among its lines as extra discount (brief §4, Q1
 * answered 2026-12-05).
 *
 * The test (exam) lines take it, in bill order: the whole taka are shared equally, the first lines taking one taka
 * more each until the remainder is used up (3 tk over 2 lines → 2 + 1), and the leftover paisa go to the first line.
 * Urgent delivery items, consumables and services take none, unless the bill has no exam line left to discount, when
 * its service lines take it the same way. A line never drops below 0 net: what it can't take passes to the next line
 * that can, exams first, then services, then any other line. Discount Not Allowed lines never take any: what no other
 * line can take is left out, so the shares may add up to less than the cut-off.
 */
final class RoundingDiscountAllocator
{
    private const int PAISA_PER_TAKA = 100;

    /**
     * Who takes the cut-off first: the first kind with a line still owing something shares it equally; the rest
     * only take what a line before them could not.
     *
     * @var list<TestItemKind>
     */
    private const array PREFERENCE = [
        TestItemKind::Exam, TestItemKind::Service, TestItemKind::UrgentDelivery, TestItemKind::Consumable,
    ];

    /**
     * @param  list<array{kind: TestItemKind, net: int, takes_rounding: bool}>  $lines  each line's kind and net after the policy discount, in bill order
     * @param  int  $cutOff  paisa to share, at most the lines' total net
     * @return list<int> each line's share in paisa, in the same order
     */
    public function allocate(array $lines, int $cutOff): array
    {
        $shares = array_fill(0, count($lines), 0);

        if ($cutOff <= 0) {
            return $shares;
        }

        $groups = $this->groupsByPreference($lines);

        if ($groups === []) {
            return $shares;
        }

        $takers = $groups[0];
        $taka = intdiv($cutOff, self::PAISA_PER_TAKA);
        $count = count($takers);
        $left = $cutOff;

        foreach ($takers as $position => $index) {
            $wanted = (intdiv($taka, $count) + ($position < $taka % $count ? 1 : 0)) * self::PAISA_PER_TAKA
                + ($position === 0 ? $cutOff % self::PAISA_PER_TAKA : 0);
            $shares[$index] = min($wanted, $lines[$index]['net']);
            $left -= $shares[$index];
        }

        foreach (array_merge(...$groups) as $index) {
            if ($left === 0) {
                break;
            }

            $extra = min($left, $lines[$index]['net'] - $shares[$index]);
            $shares[$index] += $extra;
            $left -= $extra;
        }

        return $shares;
    }

    /**
     * The indices of the lines that still owe something, grouped by kind in order of preference; empty groups left
     * out.
     *
     * @param  list<array{kind: TestItemKind, net: int, takes_rounding: bool}>  $lines
     * @return list<non-empty-list<int>>
     */
    private function groupsByPreference(array $lines): array
    {
        $groups = [];

        foreach (self::PREFERENCE as $kind) {
            $group = array_keys(array_filter($lines, fn (array $line): bool => $line['takes_rounding'] && $line['kind'] === $kind && $line['net'] > 0));

            if ($group !== []) {
                $groups[] = $group;
            }
        }

        return $groups;
    }
}
