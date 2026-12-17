<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\ChangeInvoiceDiscountData;
use Modules\Shared\Billing\Data\PricedExtraDiscount;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Exceptions\CorporateCheckupBillLocked;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Exceptions\HealthPackageBillLocked;
use Modules\Shared\Billing\Exceptions\InvoiceDiscountPending;
use Modules\Shared\Billing\Exceptions\InvoiceHasNoDue;
use Modules\Shared\Billing\Exceptions\InvoiceIsCancelled;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\InvoiceExtraDiscountPricer;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Post Order Discount: the cash in-charge sets the extra discount given on top of the bill's policy
 * (`InvoiceExtraDiscountPricer`), a flat amount or a % of the bill, with a reason. No approval step: it applies at once.
 *
 * - It replaces the bill's earlier extra discount (0 removes it); the patient type, the policy and each line's policy
 *   discount stay. The payable never drops below what was paid (`DISCOUNT_EXCEEDS_DUE`).
 * - It closes the bill's pending Exam Add discounts as approved, as requested (their lines keep General Patient's
 *   rates, and take their share of the extra discount): they leave the Exam Add approvals list.
 * - Refused: a cancelled bill (`INVOICE_CANCELLED`), a bill whose own policy discount still waits for approval
 *   (`APPROVAL_PENDING`: decided on Discount approvals first).
 *
 * Runs under the bill's gateway lock and row locks; writes one `discount_changed` row to the bill's history (the extra
 * discount and the amounts before and after) and one audit entry. Resubmitting the same `idempotency_key` returns the
 * bill without changing it again. The answer names the change (`discount_change_id`) for its print.
 */
final class ChangeInvoiceDiscount
{
    /** The longest decision remark stored on a change. */
    private const int REMARK_MAX = 500;

    public function __construct(
        private readonly InvoiceExtraDiscountPricer $pricer,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly IdempotencyGuard $idempotency,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws InvoiceIsCancelled
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     * @throws InvoiceDiscountPending
     * @throws InvoiceHasNoDue
     * @throws DiscountExceedsDue
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, ChangeInvoiceDiscountData $data): Billing
    {
        $changeId = $this->idempotency->once(
            'sh.billing.discount.change',
            $actor->id,
            $data->idempotencyKey,
            ['billing_id' => $billing->id, ...Arr::except($data->toArray(), ['idempotency_key'])],
            fn (): int => $this->recordLock->run(
                "billing:{$billing->id}:gateway",
                fn (): int => DB::transaction(fn (): int => $this->change($actor, $billing->id, $data)),
                seconds: 30,
                waitSeconds: 5,
            ),
        );

        return $this->showInvoice->withHistory($billing->refresh())->markDiscountChange($changeId);
    }

    /**
     * @return int the change's id
     *
     * @throws InvoiceIsCancelled
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     * @throws InvoiceDiscountPending
     * @throws InvoiceHasNoDue
     * @throws DiscountExceedsDue
     */
    private function change(User $actor, int $billingId, ChangeInvoiceDiscountData $data): int
    {
        $saved = BillingChange::query()
            ->where('billing_id', $billingId)
            ->where('kind', InvoiceChangeKind::DiscountChanged)
            ->where('details->idempotency_key', $data->idempotencyKey)
            ->value('id');

        if ($saved !== null) {
            return $saved;
        }

        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);
        $discount = BillingDiscount::query()->where('billing_id', $billingId)->lockForUpdate()->first();

        if ($billing->status === BillingStatus::Cancelled) {
            throw new InvoiceIsCancelled;
        }

        $billing->ensureLinesUnlocked();

        if ($discount?->isPending() ?? false) {
            throw new InvoiceDiscountPending;
        }

        $billing->setRelation('items', $billing->items()->orderBy('id')->lockForUpdate()->get());
        $priced = $this->pricer->price($billing, $data->amount, $data->rateBp);
        $oldValues = [...$this->amounts($billing), 'extra_discount_amount' => $priced->previousExtraAmount];

        $this->saveLines($priced);
        $billing->fill([
            'subtotal_amount' => $priced->totals->subtotalAmount,
            'discount_amount' => $priced->totals->discountAmount,
            'amount' => $priced->totals->amount,
        ]);
        $billing->payment_status = $billing->settledPaymentStatus();
        $billing->save();
        $discount?->update(['amount' => $priced->policyDiscountAmount]);

        $approved = $this->approvePendingAdditions($actor, $billingId, $data->reason);
        $newValues = [
            ...$this->amounts($billing),
            'extra_discount_amount' => $priced->extraAmount,
            'extra_discount_rate_bp' => $priced->rateBp,
        ];

        $change = $billing->changes()->create([
            'branch_id' => $billing->branch_id,
            'kind' => InvoiceChangeKind::DiscountChanged,
            'reason' => trim($data->reason),
            'details' => [
                'idempotency_key' => $data->idempotencyKey,
                'old' => $oldValues,
                'new' => $newValues,
                'approved_change_ids' => $approved,
            ],
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->record(
            AuditAction::InvoiceDiscountChanged,
            $billing,
            $oldValues,
            [...$newValues, 'change_id' => $change->id, 'approved_change_ids' => $approved],
            $actor,
        );

        return $change->id;
    }

    private function saveLines(PricedExtraDiscount $priced): void
    {
        foreach ($priced->items as $index => $item) {
            $line = $priced->totals->lines[$index];
            $item->update([
                'discount_rate_bp' => $line->discountRateBp,
                'discount_amount' => $line->discountAmount,
                'rounding_discount_amount' => $priced->roundingAmounts[$index],
                'extra_discount_amount' => $priced->extraShares[$index],
                'net_amount' => $line->netAmount,
            ]);
        }
    }

    /**
     * Closes the bill's pending Exam Add discounts as approved, as requested.
     *
     * @return list<int> their change ids
     */
    private function approvePendingAdditions(User $actor, int $billingId, string $reason): array
    {
        $pending = BillingChange::query()
            ->where('billing_id', $billingId)
            ->where('kind', InvoiceChangeKind::ItemsAdded)
            ->where('approval_status', DiscountApprovalStatus::Pending)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($pending as $change) {
            $change->update([
                'approval_status' => DiscountApprovalStatus::Approved,
                'approved_discount_amount' => $change->requested_discount_amount,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_remark' => Str::limit('Post Order Discount: '.trim($reason), self::REMARK_MAX, ''),
            ]);
        }

        return $pending->pluck('id')->values()->all();
    }

    /**
     * @return array{subtotal_amount: int, discount_amount: int, amount: int, paid_amount: int, due_amount: int, payment_status: string}
     */
    private function amounts(Billing $billing): array
    {
        return [
            'subtotal_amount' => $billing->subtotal_amount,
            'discount_amount' => $billing->discount_amount,
            'amount' => $billing->amount,
            'paid_amount' => $billing->paid_amount,
            'due_amount' => $billing->dueAmount(),
            'payment_status' => $billing->payment_status->value,
        ];
    }
}
