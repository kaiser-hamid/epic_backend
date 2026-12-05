<?php

namespace Modules\Shared\Billing\Services;

/**
 * Shares a discount among a bill's lines in proportion to a weight per line, in integer paisa (2026-12-05):
 *
 * - a custom discount (Requested Discount, Known Customer / VIP) by line amount, so every line gets the same %;
 * - a discount the cash in-charge changed on approval by each line's requested discount, so lines the policy left
 *   at 0 stay at 0.
 *
 * Shares are whole taka: each line gets its proportional share rounded down, the leftover taka go one each to the
 * first weighted lines, and the paisa to the first weighted line. A line never takes more than its cap (its amount):
 * the excess passes to the next line with room, weighted lines first, then the others in bill order.
 */
final class ProportionalDiscountAllocator
{
    private const int PAISA_PER_TAKA = 100;

    /**
     * @param  int  $total  paisa to share
     * @param  list<int>  $weights  each line's weight, in bill order (0 = takes a share only through spill)
     * @param  list<int>  $caps  the most each line may take, in the same order (0 = never discounted)
     * @return list<int> each line's share in paisa, in the same order; less than `$total` only when the caps don't
     *                   allow it
     */
    public function allocate(int $total, array $weights, array $caps): array
    {
        $shares = array_fill(0, count($weights), 0);
        $takers = array_keys(array_filter($weights, fn (int $weight): bool => $weight > 0));
        $weightSum = array_sum($weights);

        if ($total <= 0 || $takers === []) {
            return $shares;
        }

        $taka = intdiv($total, self::PAISA_PER_TAKA);
        $leftTaka = $taka;

        foreach ($takers as $index) {
            $shareTaka = intdiv($taka * $weights[$index], $weightSum);
            $shares[$index] = $shareTaka * self::PAISA_PER_TAKA;
            $leftTaka -= $shareTaka;
        }

        foreach ($takers as $index) {
            if ($leftTaka === 0) {
                break;
            }

            $shares[$index] += self::PAISA_PER_TAKA;
            $leftTaka--;
        }

        $shares[$takers[0]] += $total % self::PAISA_PER_TAKA;

        return $this->spill($shares, $caps, $takers);
    }

    /**
     * Caps each share and passes the excess on: weighted lines first, then the others in bill order.
     *
     * @param  list<int>  $shares
     * @param  list<int>  $caps
     * @param  list<int>  $takers
     * @return list<int>
     */
    private function spill(array $shares, array $caps, array $takers): array
    {
        $excess = 0;

        foreach ($shares as $index => $share) {
            if ($share > $caps[$index]) {
                $excess += $share - $caps[$index];
                $shares[$index] = $caps[$index];
            }
        }

        $order = [...$takers, ...array_diff(array_keys($shares), $takers)];

        foreach ($order as $index) {
            if ($excess === 0) {
                break;
            }

            $extra = min($excess, $caps[$index] - $shares[$index]);
            $shares[$index] += $extra;
            $excess -= $extra;
        }

        return $shares;
    }
}
