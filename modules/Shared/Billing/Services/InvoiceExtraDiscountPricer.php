<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Data\BillAmounts;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\PricedExtraDiscount;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * Prices Post Order Discount: an extra discount the cash in-charge gives on top of the bill's policy, for both the
 * quote and the save, so they agree.
 *
 * - The extra discount is a flat amount, or a % of the bill: the amount of its active exams and services that may be
 *   discounted (the base). It replaces the extra discount the bill had; 0 removes it. The policy and patient type stay.
 * - It is shared over those lines in proportion to their amounts (`ProportionalDiscountAllocator`), each line taking at
 *   most what it still costs after its policy discount; needles, tubes, the urgent delivery item and Discount Not
 *   Allowed items never take it.
 * - Every line keeps its policy discount and the rounding it already had; the bill's payable is floored to 10 taka
 *   again and the new cut-off, if any, is shared as rounding, so nothing the bill already gave is taken back.
 * - The payable never drops below what was paid or is charged on the payment link (`DISCOUNT_EXCEEDS_DUE`, with the
 *   largest extra discount allowed).
 */
final class InvoiceExtraDiscountPricer
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly ProportionalDiscountAllocator $allocator,
    ) {}

    /**
     * @param  Billing  $billing  with `items` loaded
     * @param  int|null  $amount  the extra discount in paisa, or
     * @param  int|null  $rateBp  a % of the base, in basis points (one of them)
     *
     * @throws DiscountExceedsDue
     */
    public function price(Billing $billing, ?int $amount, ?int $rateBp): PricedExtraDiscount
    {
        /** @var list<BillingItem> $items */
        $items = $billing->activeItems()->values()->all();
        $lines = BillAmounts::lineInputs($items);
        // What each line keeps: its policy discount and the rounding it already had.
        $kept = array_map(fn (BillingItem $item): int => $item->discount_amount - $item->extra_discount_amount, $items);
        $weights = array_map(fn (BillLineInput $line): int => $line->takesCustomDiscount() ? $line->amount() : 0, $lines);
        $caps = array_map(
            fn (BillingItem $item, int $weight, int $keep): int => $weight > 0 ? max(0, $item->amount - $keep) : 0,
            $items, $weights, $kept,
        );

        $base = array_sum($weights);
        $keptPayable = array_sum(array_map(fn (BillingItem $item, int $keep): int => $item->amount - $keep, $items, $kept));
        $max = max(0, min(array_sum($caps), $keptPayable - $billing->committedPayable()));
        $extra = $amount ?? $this->calculator->percentOf($base, (int) $rateBp);

        if ($extra > $max) {
            throw new DiscountExceedsDue($max);
        }

        $shares = $this->allocator->allocate($extra, $weights, $caps);
        $totals = $this->calculator->withPolicyDiscounts(
            $lines,
            array_map(fn (int $keep, int $share): int => $keep + $share, $kept, $shares),
        );

        return new PricedExtraDiscount(
            billing: $billing,
            items: $items,
            totals: $totals,
            extraShares: $shares,
            roundingAmounts: array_map(
                fn (BillingItem $item, int $index): int => $item->rounding_discount_amount + $totals->lines[$index]->roundingDiscountAmount,
                $items, array_keys($items),
            ),
            baseAmount: $base,
            maxAmount: $max,
            extraAmount: $extra,
            rateBp: $amount === null ? $rateBp : null,
            previousExtraAmount: array_sum(array_map(fn (BillingItem $item): int => $item->extra_discount_amount, $items)),
            policyDiscountAmount: array_sum(array_map(fn (BillingItem $item): int => $item->policyDiscountAmount(), $items)),
        );
    }
}
