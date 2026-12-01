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
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Asks the gateway live what an online bill has received (covering a missed or late webhook) and records it:
 * `Paid` once all of it arrived, `Partially paid` for less. Nothing received leaves the bill as it is. The
 * paid amount never goes down and never exceeds the payable. Any other bill is returned unchanged.
 *
 * Shares the bill's gateway lock with Resend Link (`billing:{id}:gateway`): a second click waits up to 5 seconds
 * for the first, then asks the gateway again only if the bill still waits for money.
 */
final class RefreshInvoicePayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws PaymentGatewayUnavailable
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing): Billing
    {
        return $this->recordLock->run(
            "billing:{$billing->id}:gateway",
            fn (): Billing => $this->refresh($actor, $billing->id),
            seconds: 60,
            waitSeconds: 5,
        );
    }

    /**
     * @throws PaymentGatewayUnavailable
     */
    private function refresh(User $actor, int $billingId): Billing
    {
        $billing = Billing::query()->findOrFail($billingId);

        if (! $billing->awaitsOnlinePayment()) {
            return $this->showInvoice->get($billing);
        }

        $payment = $this->gateway->paymentStatus($billing->load('patient')->onlinePaymentRequest());

        DB::transaction(fn () => $this->record($actor, $billingId, $payment));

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
