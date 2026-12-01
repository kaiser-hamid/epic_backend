<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;

/**
 * Marks an online bill's payment link expired (it lapsed at the gateway, or could not be texted), so the bill
 * form offers Resend Link. A bill no longer waiting for money is left as it is; the bill is re-read under a row
 * lock, so a payment recorded meanwhile is never overwritten.
 */
final class ExpirePaymentLink
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Billing $billing): void
    {
        DB::transaction(function () use ($billing): void {
            $billing = Billing::query()->lockForUpdate()->findOrFail($billing->id);

            if (! $billing->awaitsOnlinePayment() || $billing->payment_status === PaymentStatus::LinkExpired) {
                return;
            }

            $oldValues = $billing->only(['payment_status']);

            $billing->update(['payment_status' => PaymentStatus::LinkExpired]);

            $this->auditLogger->record(AuditAction::PaymentLinkExpired, $billing, $oldValues, $billing->only(['payment_status']));
        });
    }
}
