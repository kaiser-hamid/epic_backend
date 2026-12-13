<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\RefundInvoiceData;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Exceptions\IdempotencyKeyReused;
use Modules\Shared\Billing\Exceptions\NothingToRefund;
use Modules\Shared\Billing\Exceptions\RefundAmountMismatch;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Refund Only: pays back a bill's whole refund due (`Billing::refundDueAmount()`: everything paid on a cancelled bill)
 * in cash at the counter, with an optional reason. The amount sent is what the screen showed and must be exactly the
 * refund due (it changed meanwhile otherwise), so a bill is never refunded twice; a bill owing nothing back is refused. The refund is a `refund` row of the payment ledger
 * (the reason is its remarks) and the bill's paid amount drops by it; audited. It never cancels anything itself,
 * and the payment gateway is never asked, also for money paid online (cash at the counter, decided in `plan.md`).
 *
 * Resubmitting the same `idempotency_key` returns the bill without paying the money back again.
 */
final class RefundInvoice
{
    private const array PAYMENT_FIELDS = ['paid_amount', 'payment_status'];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws NothingToRefund
     * @throws RefundAmountMismatch
     * @throws IdempotencyKeyReused
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, RefundInvoiceData $data): Billing
    {
        $this->idempotency->once(
            'sh.billing.refund',
            $actor->id,
            $data->idempotencyKey,
            ['billing_id' => $billing->id, 'amount' => $data->amount, 'reason' => $data->reason],
            fn () => DB::transaction(fn () => $this->refund($actor, $billing->id, $data)),
        );

        return $this->showInvoice->withHistory($billing->refresh());
    }

    /**
     * @throws NothingToRefund
     * @throws RefundAmountMismatch
     * @throws IdempotencyKeyReused
     */
    private function refund(User $actor, int $billingId, RefundInvoiceData $data): void
    {
        if ($this->savedUnderKey($actor, $billingId, $data->idempotencyKey)) {
            return;
        }

        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);
        $refundDue = $billing->refundDueAmount();

        if ($refundDue === 0) {
            throw new NothingToRefund;
        }

        if ($data->amount !== $refundDue) {
            throw new RefundAmountMismatch($refundDue);
        }

        $oldValues = $billing->only(self::PAYMENT_FIELDS);

        $payment = $billing->recordPayment(BillingPaymentKind::Refund, PaymentMethod::Cash, $data->amount, $actor, [
            'remarks' => $this->cleanReason($data->reason),
            'idempotency_key' => $data->idempotencyKey,
        ]);

        $billing->paid_amount -= $data->amount;

        // A cancelled bill keeps the payment status it had; an active one (an exam cancel's overpayment) follows.
        if ($billing->status === BillingStatus::Active) {
            $billing->payment_status = $billing->settledPaymentStatus();
        }

        $billing->save();

        $this->auditLogger->record(
            AuditAction::InvoiceRefunded,
            $billing,
            $oldValues,
            [
                ...$billing->only(self::PAYMENT_FIELDS),
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'refund_due_amount' => $billing->refundDueAmount(),
            ],
            $actor,
        );
    }

    private function cleanReason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        return $reason === '' ? null : $reason;
    }

    /**
     * Whether this user already refunded under the key on this bill (a resubmit).
     *
     * @throws IdempotencyKeyReused when the key belongs to another user's payment or another bill
     */
    private function savedUnderKey(User $actor, int $billingId, string $idempotencyKey): bool
    {
        $payment = BillingPayment::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($payment === null) {
            return false;
        }

        if ($payment->received_by !== $actor->id || $payment->billing_id !== $billingId) {
            throw new IdempotencyKeyReused;
        }

        return true;
    }
}
