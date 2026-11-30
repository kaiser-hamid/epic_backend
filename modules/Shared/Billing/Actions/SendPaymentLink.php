<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Exceptions\PaymentLinkNotAllowed;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;

/**
 * Opens a payment link for an online bill's due and texts it to the patient: right after the bill is saved
 * (by the system, `$actor` null) or on Resend Link. The new link replaces the previous one, and an expired
 * bill waits for payment again. The gateway is called outside the transaction.
 */
final class SendPaymentLink
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws PaymentLinkNotAllowed
     * @throws PaymentGatewayUnavailable
     */
    public function handle(?User $actor, Billing $billing): Billing
    {
        if (! $billing->awaitsOnlinePayment()) {
            throw new PaymentLinkNotAllowed;
        }

        $link = $this->gateway->requestPayment($billing->loadMissing('patient')->onlinePaymentRequest());

        DB::transaction(function () use ($actor, $billing, $link): void {
            $oldValues = $billing->only(['payment_status', 'gateway_reference']);

            $billing->update([
                'gateway_reference' => $link->reference,
                'payment_status' => $billing->paid_amount > 0 ? PaymentStatus::PartiallyPaid : PaymentStatus::AwaitingPayment,
            ]);

            $this->auditLogger->record(
                AuditAction::PaymentLinkSent,
                $billing,
                oldValues: $oldValues,
                newValues: $billing->only(['payment_status', 'gateway_reference']),
                actor: $actor,
            );
        });

        return $this->showInvoice->get($billing);
    }
}
