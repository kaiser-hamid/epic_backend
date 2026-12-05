<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\TestItemKind;

/**
 * One line to price: the catalog rate snapshot, the item's kind (which lines take the bill's rounding and a custom
 * discount), the discount group it is discounted under (null = never by a policy's group rates) and the item's own
 * discount override (basis points; null follows the policy, 0 is never discounted).
 */
final readonly class BillLineInput
{
    public function __construct(
        public int $testItemId,
        public int $quantity,
        public int $rate,
        public TestItemKind $kind = TestItemKind::Exam,
        public ?DiscountGroup $discountGroup = null,
        public ?int $itemDiscountRateBp = null,
    ) {}

    public function amount(): int
    {
        return $this->rate * $this->quantity;
    }

    /**
     * Whether a custom discount reaches this line: tests and services of every department, not urgent delivery
     * items, consumables or items never discounted.
     */
    public function takesCustomDiscount(): bool
    {
        return in_array($this->kind, [TestItemKind::Exam, TestItemKind::Service], true) && $this->itemDiscountRateBp !== 0;
    }
}
