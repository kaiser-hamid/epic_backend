<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * A bill repriced with an extra discount on top of its policy (`InvoiceExtraDiscountPricer`), for the quote and the
 * save. `items` are the bill's active lines in bill order; `totals` has one priced line per item, in the same order,
 * and covers the whole bill. Per line, `extraShares` is its share of the extra discount and `roundingAmounts` its
 * rounding after the change (what it had, plus its share of any new cut-off).
 *
 * `baseAmount` is the amount of the lines an extra discount reaches (exams and services that may be discounted): a
 * typed % is a share of it. `maxAmount` is the largest extra discount allowed: never past those lines' payable, and
 * never so large that the payable drops below what was paid. `previousExtraAmount` is the extra discount the bill had.
 */
final readonly class PricedExtraDiscount
{
    /**
     * @param  list<BillingItem>  $items
     * @param  list<int>  $extraShares
     * @param  list<int>  $roundingAmounts
     */
    public function __construct(
        public Billing $billing,
        public array $items,
        public InvoiceTotals $totals,
        public array $extraShares,
        public array $roundingAmounts,
        public int $baseAmount,
        public int $maxAmount,
        public int $extraAmount,
        public ?int $rateBp,
        public int $previousExtraAmount,
        public int $policyDiscountAmount,
    ) {}
}
