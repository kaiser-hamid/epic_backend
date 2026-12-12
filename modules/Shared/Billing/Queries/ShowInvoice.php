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

    /**
     * The bill as `get()` gives it, plus its history (the changes made after it was saved), newest first, and its
     * payments, oldest first: what the post-order forms show.
     */
    public function withHistory(Billing $billing): Billing
    {
        return $this->get($billing)->load([
            'changes' => fn (HasMany $query) => $query->latest('id'),
            'changes.creator',
            'payments' => fn (HasMany $query) => $query->oldest('id'),
            'payments.receiver',
        ]);
    }
}
