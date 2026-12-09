<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\TestItemKind;

/**
 * A priced bill line in paisa: `amount` is gross (rate × quantity) and `netAmount` = amount − discountAmount.
 * `discountAmount` is the policy's discount plus the line's share of the bill's rounding (`roundingDiscountAmount`);
 * `discountRateBp` is the effective rate (discountAmount ÷ amount, half up to the basis point), or the policy's rate
 * when the line got no discount (null when the bill has no policy). `discountNotAllowed`: the item was Discount Not
 * Allowed when billed (snapshotted on the line, so an approval never discounts it).
 */
final readonly class PricedLine
{
    public function __construct(
        public int $testItemId,
        public int $quantity,
        public int $rate,
        public int $amount,
        public TestItemKind $kind,
        public ?DiscountGroup $discountGroup,
        public ?int $discountRateBp,
        public int $discountAmount,
        public int $roundingDiscountAmount,
        public int $netAmount,
        public bool $discountNotAllowed = false,
    ) {}
}
