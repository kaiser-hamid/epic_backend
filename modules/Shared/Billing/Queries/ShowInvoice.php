<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\InvoiceCancellationGate;

/**
 * A bill with what its screens and prints show. Lines come in bill order (the needles and containers the server
 * added last). An active bill also learns whether any test on it was taken (`InvoiceCancellationGate`), so it
 * offers Cancel only while none was.
 */
final class ShowInvoice
{
    public function __construct(private readonly InvoiceCancellationGate $cancellationGate) {}

    public function get(Billing $billing): Billing
    {
        $billing->load([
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

        return $billing->markTestsUntaken(
            $billing->status === BillingStatus::Active && $this->cancellationGate->takenTestType($billing) === null,
        );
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
