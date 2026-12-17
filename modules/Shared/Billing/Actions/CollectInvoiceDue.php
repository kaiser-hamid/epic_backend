<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CollectDueData;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Exceptions\CorporateCheckupDueLocked;
use Modules\Shared\Billing\Exceptions\IdempotencyKeyReused;
use Modules\Shared\Billing\Exceptions\InvoiceIsCancelled;
use Modules\Shared\Billing\Exceptions\PaymentExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Due Collection: takes all or part of a bill's due, in cash at the counter or by Other Payment (with its provider and
 * transaction id). The amount is at least 1 paisa and at most the due; a cancelled bill takes nothing, nor does a
 * corporate checkup bill, whose due the company settles (`CORPORATE_CHECKUP_DUE_LOCKED`). The payment is
 * a `due_collection` row of the payment ledger, the bill's paid amount rises by it and its payment status follows;
 * audited.
 *
 * Resubmitting the same `idempotency_key` returns the bill without taking the money again.
 */
final class CollectInvoiceDue
{
    private const array PAYMENT_FIELDS = ['paid_amount', 'payment_status'];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws InvoiceIsCancelled
     * @throws CorporateCheckupDueLocked
     * @throws PaymentExceedsDue
     * @throws IdempotencyKeyReused
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, CollectDueData $data): Billing
    {
        $this->idempotency->once(
            'sh.billing.due.collect',
            $actor->id,
            $data->idempotencyKey,
            ['billing_id' => $billing->id, ...$data->except('idempotency_key')->toArray()],
            fn () => DB::transaction(fn () => $this->collect($actor, $billing->id, $data)),
        );

        return $this->showInvoice->withHistory($billing->refresh());
    }

    /**
     * @throws InvoiceIsCancelled
     * @throws CorporateCheckupDueLocked
     * @throws PaymentExceedsDue
     * @throws IdempotencyKeyReused
     */
    private function collect(User $actor, int $billingId, CollectDueData $data): void
    {
        if ($this->savedUnderKey($actor, $billingId, $data->idempotencyKey)) {
            return;
        }

        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

        if ($billing->status === BillingStatus::Cancelled) {
            throw new InvoiceIsCancelled;
        }

        $billing->ensureDueCollectable();

        if ($data->amount > $billing->dueAmount()) {
            throw new PaymentExceedsDue(max(0, $billing->dueAmount()));
        }

        $oldValues = $billing->only(self::PAYMENT_FIELDS);

        $payment = $billing->recordPayment(BillingPaymentKind::DueCollection, $data->paymentMethod, $data->amount, $actor, [
            'remarks' => $this->cleanRemarks($data->remarks),
            'idempotency_key' => $data->idempotencyKey,
            'provider' => $data->paymentProvider,
            'transaction_id' => $data->transactionId,
        ]);

        $billing->paid_amount += $data->amount;
        $billing->payment_status = $billing->settledPaymentStatus();
        $billing->save();

        $this->auditLogger->record(
            AuditAction::InvoiceDueCollected,
            $billing,
            $oldValues,
            [
                ...$billing->only(self::PAYMENT_FIELDS),
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'payment_method' => $data->paymentMethod,
                'payment_provider' => $data->paymentProvider,
                'transaction_id' => $data->transactionId,
            ],
            $actor,
        );
    }

    /**
     * Whether this user already collected under the key on this bill (a resubmit).
     *
     * @throws IdempotencyKeyReused when the key belongs to another user's collection or another bill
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

    private function cleanRemarks(?string $remarks): ?string
    {
        $remarks = trim((string) $remarks);

        return $remarks === '' ? null : $remarks;
    }
}
