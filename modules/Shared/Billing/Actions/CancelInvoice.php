<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\CancelInvoiceData;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Exceptions\InvoiceHasPayment;
use Modules\Shared\Billing\Exceptions\InvoiceOpenedRecord;
use Modules\Shared\Billing\Exceptions\OnlinePaymentAlreadyReceived;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Cancels a bill with a reason. Only a bill nothing was paid on (refunds are not supported yet) and that opened no
 * module record (a Blood Bank case) may be cancelled; a cancelled bill is returned unchanged.
 *
 * An online bill's payment link is closed at the gateway first, so the patient can no longer pay it. When the
 * gateway answers that the patient already paid, that payment is recorded (RecordGatewayPayment) and the cancel is
 * refused. Runs under the bill's gateway lock (`billing:{id}:gateway`), so no Resend Link, Refresh or sync of the
 * same bill runs meanwhile, and the queued first link is never sent for a cancelled bill.
 */
final class CancelInvoice
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly RecordGatewayPayment $recordGatewayPayment,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws InvoiceHasPayment
     * @throws InvoiceOpenedRecord
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, CancelInvoiceData $data): Billing
    {
        return $this->recordLock->run(
            "billing:{$billing->id}:gateway",
            fn (): Billing => $this->cancel($actor, $billing->id, $data),
            seconds: 60,
            waitSeconds: 5,
        );
    }

    /**
     * @throws InvoiceHasPayment
     * @throws InvoiceOpenedRecord
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    private function cancel(User $actor, int $billingId, CancelInvoiceData $data): Billing
    {
        $billing = Billing::query()->with('items')->findOrFail($billingId);

        if ($billing->status === BillingStatus::Cancelled) {
            return $this->showInvoice->get($billing);
        }

        $this->ensureCancellable($billing);

        if ($billing->payment_method === PaymentMethod::Online && $billing->gateway_reference !== null) {
            $this->closePaymentLink($actor, $billing);
        }

        DB::transaction(fn () => $this->record($actor, $billingId, $data->reason));

        return $this->showInvoice->get($billing->refresh());
    }

    /**
     * @throws InvoiceHasPayment
     * @throws InvoiceOpenedRecord
     */
    private function ensureCancellable(Billing $billing): void
    {
        if ($billing->paid_amount > 0) {
            throw new InvoiceHasPayment;
        }

        if ($billing->opensRecord()) {
            throw new InvoiceOpenedRecord;
        }
    }

    /**
     * @throws InvoiceHasPayment when the patient paid online meanwhile (now recorded)
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    private function closePaymentLink(User $actor, Billing $billing): void
    {
        try {
            $this->gateway->disablePaymentLink($billing->invoice_no);
        } catch (OnlinePaymentAlreadyReceived) {
            $this->recordGatewayPayment->handle($actor, $billing->id, $this->gateway->verifyPayment($billing->invoice_no));

            throw new InvoiceHasPayment;
        }
    }

    /**
     * @throws InvoiceHasPayment
     */
    private function record(User $actor, int $billingId, string $reason): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

        // Paid at the counter or recorded from the gateway while the link was being closed.
        if ($billing->paid_amount > 0) {
            throw new InvoiceHasPayment;
        }

        $fields = ['status', 'cancelled_at', 'cancelled_by', 'cancellation_reason'];
        $oldValues = $billing->only($fields);

        $billing->update([
            'status' => BillingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancellation_reason' => $reason,
        ]);

        $this->auditLogger->record(AuditAction::InvoiceCancelled, $billing, $oldValues, $billing->only($fields), $actor);
    }
}
