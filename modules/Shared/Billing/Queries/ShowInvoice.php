<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\Billing\Models\Billing;

/**
 * A bill with what its screens and prints show. Lines come in bill order (the needles and containers the server
 * added last).
 */
final class ShowInvoice
{
    public function get(Billing $billing): Billing
    {
        return $billing->load([
            'patient',
            'discount.decider',
            'items' => fn (HasMany $query) => $query->orderBy('id'),
            'items.testItem',
            'referral.doctor',
            'referral.secondDoctor',
            'referral.referredByStaff',
            'creator',
            'canceller',
            'documents',
        ]);
    }
}
