<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Where a bill's discount stands. `NotRequired`: its policy needs no approval. `Pending`: saved with the discount,
 * waiting for the cash in-charge. `Approved` (as is or with a changed amount) and `Rejected` (the discount came off
 * and became due) are final.
 */
enum DiscountApprovalStatus: string
{
    case NotRequired = 'not_required';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
