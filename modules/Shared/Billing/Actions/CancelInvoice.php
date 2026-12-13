<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\CancelInvoiceData;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Exceptions\InvoiceTestTaken;
use Modules\Shared\Billing\Exceptions\OnlinePaymentAlreadyReceived;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\InvoiceCancellationGate;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Order Cancel: cancels a whole bill with a reason, paid or not. Everything paid on it becomes refund due
 * (`Billing::refundDueAmount()`), paid out later by Refund Only; the payment ledger is left as it is. A bill with a
 * test already taken is refused (`InvoiceCancellationGate`: each test type's module answers, e.g. Blood Bank once a
 * case was opened; Pathology and Imaging through a placeholder that always allows for now); a cancelled bill is
 * returned unchanged.
 *
 * An online bill's payment link is closed at the gateway first, so the patient can no longer pay it. When the
 * gateway answers that the patient already paid, that payment is recorded (RecordGatewayPayment) and the cancel
 * goes on, so it is refunded with the rest. Runs under the bill's gateway lock (`billing:{id}:gateway`), so no
 * Resend Link, Refresh or sync of the same bill runs meanwhile, and the queued first link is never sent for a
 * cancelled bill.
 *
 * Writes one `order_cancelled` row to the bill's history (status and refund due, before and after) and one audit
 * entry.
 */
final class CancelInvoice
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly RecordGatewayPayment $recordGatewayPayment,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly RecordLock $recordLock,
        private readonly InvoiceCancellationGate $cancellationGate,
    ) {}

    /**
     * @throws InvoiceTestTaken
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, CancelInvoiceData $data): Billing
    {
        $this->recordLock->run(
            "billing:{$billing->id}:gateway",
            fn () => $this->cancel($actor, $billing->id, $data),
            seconds: 60,
            waitSeconds: 5,
        );

        return $this->showInvoice->withHistory($billing->refresh());
    }

    /**
     * @throws InvoiceTestTaken
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    private function cancel(User $actor, int $billingId, CancelInvoiceData $data): void
    {
        $billing = Billing::query()->with('items')->findOrFail($billingId);

        if ($billing->status === BillingStatus::Cancelled) {
            return;
        }

        $takenTestType = $this->cancellationGate->takenTestType($billing);

        if ($takenTestType !== null) {
            throw new InvoiceTestTaken($takenTestType);
        }

        if ($billing->payment_method === PaymentMethod::Online && $billing->gateway_reference !== null) {
            $this->closePaymentLink($actor, $billing);
        }

        DB::transaction(fn () => $this->record($actor, $billingId, $data->reason));
    }

    /**
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    private function closePaymentLink(User $actor, Billing $billing): void
    {
        try {
            $this->gateway->disablePaymentLink($billing->invoice_no);
        } catch (OnlinePaymentAlreadyReceived) {
            // The patient paid online meanwhile: record it, so it is refunded with the rest.
            $this->recordGatewayPayment->handle($actor, $billing->id, $this->gateway->verifyPayment($billing->invoice_no));
        }
    }

    private function record(User $actor, int $billingId, string $reason): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

        if ($billing->status === BillingStatus::Cancelled) {
            return;
        }

        $fields = ['status', 'cancelled_at', 'cancelled_by', 'cancellation_reason'];
        $oldValues = $billing->only($fields);
        $oldRefundDue = $billing->refundDueAmount();

        $billing->update([
            'status' => BillingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancellation_reason' => $reason,
        ]);

        $billing->changes()->create([
            'branch_id' => $billing->branch_id,
            'kind' => InvoiceChangeKind::OrderCancelled,
            'reason' => $reason,
            'details' => [
                'old' => ['status' => BillingStatus::Active->value, 'refund_due_amount' => $oldRefundDue],
                'new' => ['status' => BillingStatus::Cancelled->value, 'refund_due_amount' => $billing->refundDueAmount()],
            ],
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->record(
            AuditAction::InvoiceCancelled,
            $billing,
            $oldValues,
            [...$billing->only($fields), 'refund_due_amount' => $billing->refundDueAmount()],
            $actor,
        );
    }
}
