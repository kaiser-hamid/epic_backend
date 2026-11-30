<?php

namespace Modules\Shared\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An online bill was saved; its payment link still has to be texted to the patient.
 */
final class OnlineInvoiceIssued implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $billingId) {}
}
