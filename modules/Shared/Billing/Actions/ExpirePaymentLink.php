<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;

/**
 * Marks an online bill's payment link expired (it lapsed at the gateway, or could not be texted), so the bill
 * form offers Resend Link. A bill no longer waiting for money is left as it is.
 */
final class ExpirePaymentLink
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Billing $billing): void
    {
        if (! $billing->awaitsOnlinePayment() || $billing->payment_status === PaymentStatus::LinkExpired) {
            return;
        }

        DB::transaction(function () use ($billing): void {
            $oldValues = $billing->only(['payment_status']);

            $billing->update(['payment_status' => PaymentStatus::LinkExpired]);

            $this->auditLogger->record(AuditAction::PaymentLinkExpired, $billing, $oldValues, $billing->only(['payment_status']));
        });
    }
}
