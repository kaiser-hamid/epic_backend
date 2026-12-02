<?php

namespace Modules\Shared\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An online bill's payment link is open at the gateway (sent first, or again on Resend Link); it still has to be
 * texted to the patient.
 */
final class PaymentLinkOpened implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $billingId, public readonly string $url) {}
}
