<?php

namespace Modules\Shared\Billing\Data;

/**
 * A bill's money in paisa: `subtotalAmount` − `discountAmount` = `amount` (the payable, a multiple of 10 taka).
 * `discountAmount` is the line discounts' sum: the policy's part (`policyDiscountAmount`) plus the cut-off from
 * flooring the payable (`roundingDiscountAmount`).
 */
final readonly class InvoiceTotals
{
    /**
     * @param  list<PricedLine>  $lines
     */
    public function __construct(
        public array $lines,
        public int $subtotalAmount,
        public int $discountAmount,
        public int $policyDiscountAmount,
        public int $roundingDiscountAmount,
        public int $amount,
    ) {}
}
