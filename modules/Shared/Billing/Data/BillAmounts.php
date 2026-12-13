<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Models\BillingItem;

/**
 * A bill's amounts in paisa, summed from lines that are kept as they are, plus (`plus()`) the totals of the lines being
 * priced again. Used where only some of a bill's lines are repriced (Exam Add, a discount decided on some lines), so the
 * kept lines' discounts and roundings are never changed or taken back.
 */
final readonly class BillAmounts
{
    public function __construct(
        public int $subtotalAmount,
        public int $discountAmount,
        public int $amount,
        public int $policyDiscountAmount,
    ) {}

    /**
     * @param  list<BillingItem>  $items
     */
    public static function of(array $items): self
    {
        $sum = fn (callable $value): int => array_sum(array_map($value, $items));

        return new self(
            subtotalAmount: $sum(fn (BillingItem $item): int => $item->amount),
            discountAmount: $sum(fn (BillingItem $item): int => $item->discount_amount),
            amount: $sum(fn (BillingItem $item): int => $item->net_amount),
            policyDiscountAmount: $sum(fn (BillingItem $item): int => $item->discount_amount - $item->rounding_discount_amount),
        );
    }

    public function plus(InvoiceTotals $totals): self
    {
        return new self(
            subtotalAmount: $this->subtotalAmount + $totals->subtotalAmount,
            discountAmount: $this->discountAmount + $totals->discountAmount,
            amount: $this->amount + $totals->amount,
            policyDiscountAmount: $this->policyDiscountAmount + $totals->policyDiscountAmount,
        );
    }

    /**
     * Saved lines as lines to price again, in the same order.
     *
     * @param  list<BillingItem>  $items
     * @return list<BillLineInput>
     */
    public static function lineInputs(array $items): array
    {
        return array_map(fn (BillingItem $item): BillLineInput => new BillLineInput(
            testItemId: $item->test_item_id,
            quantity: $item->quantity,
            rate: $item->rate,
            kind: $item->item_kind,
            discountGroup: $item->discount_group,
            discountNotAllowed: $item->discount_not_allowed,
        ), $items);
    }
}
