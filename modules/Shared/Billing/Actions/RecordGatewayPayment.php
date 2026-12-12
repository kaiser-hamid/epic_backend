<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\PaymentLinkStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;

/**
 * Records on an online bill what the gateway reported (on Refresh, or the minute sync, where
 * `$actor` is null for the system):
 *
 * - the gateway says the link is paid (`isPaid`, final): what it received is recorded as paid, as if paid at the
 *   counter, and settles the online part (`online_payable_amount` becomes that amount, so the bill prints); `Paid`
 *   when nothing is owed, else `Due` for the rest, with the transaction number. Never more than the bill's amount.
 * - money received without that: `Partially paid` while less than the link amount (`online_payable_amount`)
 *   arrived; once it all arrived, `Paid` when nothing is owed, else `Due` (the rest of the bill, or a pending
 *   discount, stays due). The paid amount never goes down and never exceeds the link amount.
 * - nothing received: `Awaiting payment` while the link is open; `Link expired` once it expired with no payment
 *   under way, or when the gateway does not know the bill, so the form offers Resend Link. A link staff disabled is
 *   left to the flow that disabled it.
 *
 * A bill no longer waiting for money is left as it is. The bill is re-read under a row lock, so a payment recorded
 * meanwhile is never overwritten. Returns whether the bill changed.
 */
final class RecordGatewayPayment
{
    private const array PAYMENT_FIELDS = ['paid_amount', 'payment_status', 'gateway_transaction_no'];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(?User $actor, int $billingId, GatewayPayment $payment): bool
    {
        return DB::transaction(function () use ($actor, $billingId, $payment): bool {
            $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

            if (! $billing->awaitsOnlinePayment()) {
                return false;
            }

            if ($payment->isPaid && $payment->paidAmount > 0) {
                $this->recordSettled($actor, $billing, $payment);

                return true;
            }

            $paidAmount = min(max($payment->paidAmount, $billing->paid_amount), $billing->linkAmount());

            if ($paidAmount > $billing->paid_amount) {
                $this->recordPaid($actor, $billing, $paidAmount, $payment->transactionNo);

                return true;
            }

            $status = $this->unpaidStatus($billing, $payment);

            if ($status === null || $status === $billing->payment_status) {
                return false;
            }

            $oldValues = $billing->only(['payment_status']);

            $billing->update(['payment_status' => $status]);

            $this->auditLogger->record(
                $status === PaymentStatus::LinkExpired ? AuditAction::PaymentLinkExpired : AuditAction::InvoicePaymentUpdated,
                $billing,
                $oldValues,
                $billing->only(['payment_status']),
                $actor,
            );

            return true;
        });
    }

    private function recordPaid(?User $actor, Billing $billing, int $paidAmount, ?string $transactionNo): void
    {
        $oldValues = $billing->only(self::PAYMENT_FIELDS);
        $this->recordIncrease($actor, $billing, $paidAmount, $transactionNo);

        $billing->update([
            'paid_amount' => $paidAmount,
            'payment_status' => match (true) {
                $paidAmount < $billing->linkAmount() => PaymentStatus::PartiallyPaid,
                $paidAmount >= $billing->amount => PaymentStatus::Paid,
                default => PaymentStatus::Due,
            },
            'gateway_transaction_no' => $transactionNo ?? $billing->gateway_transaction_no,
        ]);

        $this->auditLogger->record(AuditAction::InvoicePaymentUpdated, $billing, $oldValues, $billing->only(self::PAYMENT_FIELDS), $actor);
    }

    /**
     * The link is paid: what arrived is the bill's paid amount and the whole online part, the rest due at the counter.
     */
    private function recordSettled(?User $actor, Billing $billing, GatewayPayment $payment): void
    {
        $oldValues = $billing->only([...self::PAYMENT_FIELDS, 'online_payable_amount']);
        $paidAmount = min(max($payment->paidAmount, $billing->paid_amount), $billing->amount);
        $this->recordIncrease($actor, $billing, $paidAmount, $payment->transactionNo);

        $billing->update([
            'paid_amount' => $paidAmount,
            'online_payable_amount' => $paidAmount,
            'payment_status' => $paidAmount >= $billing->amount ? PaymentStatus::Paid : PaymentStatus::Due,
            'gateway_transaction_no' => $payment->transactionNo ?? $billing->gateway_transaction_no,
        ]);

        $this->auditLogger->record(
            AuditAction::InvoicePaymentUpdated,
            $billing,
            $oldValues,
            $billing->only([...self::PAYMENT_FIELDS, 'online_payable_amount']),
            $actor,
        );
    }

    /**
     * Adds what arrived since the last recorded payment to the ledger, as the bill's initial (online) payment.
     */
    private function recordIncrease(?User $actor, Billing $billing, int $paidAmount, ?string $transactionNo): void
    {
        if ($paidAmount > $billing->paid_amount) {
            $billing->recordPayment(
                BillingPaymentKind::Initial,
                PaymentMethod::Online,
                $paidAmount - $billing->paid_amount,
                $actor,
                ['gateway_transaction_no' => $transactionNo ?? $billing->gateway_transaction_no],
            );
        }
    }

    /**
     * The status of a bill that received nothing new, from its link; null leaves it as it is. A part-paid bill
     * stays part-paid.
     */
    private function unpaidStatus(Billing $billing, GatewayPayment $payment): ?PaymentStatus
    {
        if ($billing->paid_amount > 0) {
            return null;
        }

        return match ($payment->linkStatus) {
            PaymentLinkStatus::Active => PaymentStatus::AwaitingPayment,
            PaymentLinkStatus::Expired, PaymentLinkStatus::Unregistered => $payment->inProgress ? null : PaymentStatus::LinkExpired,
            PaymentLinkStatus::Disabled => null,
        };
    }
}
