<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;

/**
 * Asks the gateway live what an online bill has received (covering a missed or late webhook) and records it:
 * `Paid` once all of it arrived, `Partially paid` for less. Nothing received leaves the bill as it is. The
 * paid amount never goes down and never exceeds the payable. Any other bill is returned unchanged.
 */
final class RefreshInvoicePayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws PaymentGatewayUnavailable
     */
    public function handle(User $actor, Billing $billing): Billing
    {
        if (! $billing->awaitsOnlinePayment()) {
            return $this->showInvoice->get($billing);
        }

        $payment = $this->gateway->paymentStatus($billing->loadMissing('patient')->onlinePaymentRequest());

        DB::transaction(fn () => $this->record($actor, $billing->id, $payment));

        return $this->showInvoice->get($billing->refresh());
    }

    private function record(User $actor, int $billingId, GatewayPayment $payment): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);
        $paidAmount = min(max($payment->paidAmount, $billing->paid_amount), $billing->amount);

        if ($paidAmount === $billing->paid_amount) {
            return;
        }

        $fields = ['paid_amount', 'payment_status', 'gateway_transaction_no'];
        $oldValues = $billing->only($fields);

        $billing->update([
            'paid_amount' => $paidAmount,
            'payment_status' => $paidAmount === $billing->amount ? PaymentStatus::Paid : PaymentStatus::PartiallyPaid,
            'gateway_transaction_no' => $payment->transactionNo ?? $billing->gateway_transaction_no,
        ]);

        $this->auditLogger->record(AuditAction::InvoicePaymentUpdated, $billing, $oldValues, $billing->only($fields), $actor);
    }
}
