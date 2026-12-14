<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\DiscountApprovalType;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;

/**
 * One row of the Discount approvals list: a bill whose own discount needs approval (`billing`), or an Exam Add whose
 * new lines' discount does (`change`).
 */
final readonly class DiscountApprovalEntry
{
    public function __construct(
        public DiscountApprovalType $type,
        public ?Billing $billing = null,
        public ?BillingChange $change = null,
    ) {}

    public function key(): string
    {
        return $this->type->value.':'.($this->billing->id ?? $this->change?->id);
    }
}
