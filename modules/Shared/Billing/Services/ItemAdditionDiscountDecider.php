<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\BillAmounts;
use Modules\Shared\Billing\Enums\BillingItemStatus;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Exceptions\DiscountAlreadyDecided;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * Decides the pending discount on the lines one Exam Add put on a bill: the cash in-charge keeps the requested amount,
 * approves another one (spread over those lines in proportion to what each asked) or rejects it (0). Only that
 * change's lines are repriced; every other line is kept exactly as it is, and those lines take the cut that floors
 * the whole bill to 10 taka, so nothing the bill already gave is taken back. The discount can never push the payable below what was already paid or charged
 * (`DISCOUNT_EXCEEDS_DUE`). Records the decision on the change, plus one audit entry.
 */
final class ItemAdditionDiscountDecider
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly ProportionalDiscountAllocator $allocator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws DiscountAlreadyDecided
     * @throws DiscountExceedsDue
     */
    public function decide(User $actor, int $changeId, DiscountApprovalStatus $decision, int $approvedAmount, ?string $remark): void
    {
        DB::transaction(function () use ($actor, $changeId, $decision, $approvedAmount, $remark): void {
            $change = BillingChange::query()->lockForUpdate()->findOrFail($changeId);
            $billing = Billing::query()->lockForUpdate()->findOrFail($change->billing_id);

            if ($billing->status !== BillingStatus::Active || ! $change->isPending()) {
                throw new DiscountAlreadyDecided;
            }

            /** @var list<BillingItem> $items */
            $items = $billing->items()->where('status', BillingItemStatus::Active)->orderBy('id')->lockForUpdate()->get()->all();
            $billing->setRelation('items', collect($items));

            $own = array_values(array_filter($items, fn (BillingItem $item): bool => $item->added_in_change_id === $change->id));
            $others = BillAmounts::of(array_values(array_filter($items, fn (BillingItem $item): bool => $item->added_in_change_id !== $change->id)));
            $requested = array_map(fn (BillingItem $item): int => $item->discount_amount - $item->rounding_discount_amount, $own);
            $caps = array_map(fn (BillingItem $item, int $share): int => $share > 0 ? $item->amount : 0, $own, $requested);
            $allocated = $this->allocator->allocate($approvedAmount, $requested, $caps);
            $totals = $this->calculator->withPolicyDiscounts(BillAmounts::lineInputs($own), $allocated, $others->amount);
            $bill = $others->plus($totals);

            if (array_sum($allocated) < $approvedAmount || $bill->amount < $billing->committedAmount()) {
                throw new DiscountExceedsDue($billing->additionDiscountLimits($change->id)['max_amount']);
            }

            $oldValues = [
                ...$billing->only(['discount_amount', 'amount', 'payment_status']),
                'change' => ['id' => $change->id, 'approval_status' => $change->approval_status?->value],
            ];

            foreach ($own as $index => $item) {
                $line = $totals->lines[$index];
                $item->update([
                    'discount_rate_bp' => $line->discountRateBp,
                    'discount_amount' => $line->discountAmount,
                    'rounding_discount_amount' => $line->roundingDiscountAmount,
                    'net_amount' => $line->netAmount,
                ]);
            }

            $billing->fill(['discount_amount' => $bill->discountAmount, 'amount' => $bill->amount]);
            $billing->payment_status = $billing->settledPaymentStatus();
            $billing->save();
            BillingDiscount::query()->where('billing_id', $billing->id)->update(['amount' => $bill->policyDiscountAmount]);

            $change->update([
                'approval_status' => $decision,
                'approved_discount_amount' => array_sum($allocated),
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_remark' => $remark,
            ]);

            $this->auditLogger->record(
                $decision === DiscountApprovalStatus::Rejected ? AuditAction::InvoiceItemAdditionRejected : AuditAction::InvoiceItemAdditionApproved,
                $billing,
                $oldValues,
                [
                    ...$billing->only(['discount_amount', 'amount', 'payment_status']),
                    'change' => [
                        'id' => $change->id,
                        'approval_status' => $decision->value,
                        'approved_discount_amount' => $change->approved_discount_amount,
                        'decision_remark' => $remark,
                    ],
                ],
                $actor,
            );
        });
    }
}
