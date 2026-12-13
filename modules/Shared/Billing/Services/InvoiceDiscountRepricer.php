<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\BillAmounts;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Enums\BillingItemStatus;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Exceptions\DiscountAlreadyDecided;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * Records the cash in-charge's final decision on a bill's pending discount and reprices the bill to match.
 *
 * - The discount in force becomes `$approvedAmount` (paisa; the requested one when approved as is, 0 when
 *   rejected). It is shared among the lines in proportion to each line's requested discount
 *   (`ProportionalDiscountAllocator`), so lines the policy left at 0 stay at 0. Lines an Exam Add put on the bill are
 *   kept as they are; the bill's own lines take the cut that floors the whole bill to 10 taka (`InvoiceCalculator`).
 * - It may be smaller or larger than requested. Larger by at most the due: the new payable never drops below what was
 *   paid or is charged on the payment link (`Billing::committedAmount()`), and the discount never past the lines it
 *   covers (`DiscountExceedsDue`, with the largest amount allowed).
 * - What is no longer discounted becomes due: the payment status follows (`Billing::settledPaymentStatus()`).
 * - Runs under row locks in one transaction and is audited with the old and new amounts, line by line.
 */
final class InvoiceDiscountRepricer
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
    public function decide(User $actor, int $billingId, DiscountApprovalStatus $decision, int $approvedAmount, ?string $remark): void
    {
        DB::transaction(function () use ($actor, $billingId, $decision, $approvedAmount, $remark): void {
            $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);
            $discount = BillingDiscount::query()->where('billing_id', $billingId)->lockForUpdate()->first();

            if ($billing->status !== BillingStatus::Active || $discount === null || ! $discount->isPending()) {
                throw new DiscountAlreadyDecided;
            }

            /** @var list<BillingItem> $items */
            $items = $billing->items()->where('status', BillingItemStatus::Active)->orderBy('id')->lockForUpdate()->get()->all();
            // Lines an Exam Add put on the bill are kept as they are: their discount is decided on that change.
            $own = array_values(array_filter($items, fn (BillingItem $item): bool => $item->added_in_change_id === null));
            $others = BillAmounts::of(array_values(array_filter($items, fn (BillingItem $item): bool => $item->added_in_change_id !== null)));
            $requested = array_map(fn (BillingItem $item): int => $item->discount_amount - $item->rounding_discount_amount, $own);
            $caps = array_map(fn (BillingItem $item, int $share): int => $share > 0 ? $item->amount : 0, $own, $requested);
            $allocated = $this->allocator->allocate($approvedAmount, $requested, $caps);
            $totals = $this->calculator->withPolicyDiscounts(BillAmounts::lineInputs($own), $allocated, $others->amount);
            $bill = $others->plus($totals);

            if (array_sum($allocated) < $approvedAmount || $bill->amount < $billing->committedAmount()) {
                throw new DiscountExceedsDue($billing->setRelation('items', collect($items))->discountLimits()['max_amount']);
            }

            $oldValues = [
                ...$billing->only(['discount_amount', 'amount', 'payment_status']),
                'discount' => $discount->only(['amount', 'approval_status']),
                'items' => array_map(fn (BillingItem $item): array => $item->only(['id', 'discount_rate_bp', 'discount_amount', 'rounding_discount_amount', 'net_amount']), $items),
            ];

            foreach ($own as $index => $item) {
                $this->repriceLine($item, $totals->lines[$index]);
            }

            $billing->fill(['discount_amount' => $bill->discountAmount, 'amount' => $bill->amount]);
            $billing->payment_status = $billing->settledPaymentStatus();
            $billing->save();

            $discount->update([
                'amount' => $bill->policyDiscountAmount,
                'approval_status' => $decision,
                'approved_amount' => $totals->policyDiscountAmount,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_remark' => $remark,
            ]);

            $this->auditLogger->record(
                $decision === DiscountApprovalStatus::Rejected ? AuditAction::InvoiceDiscountRejected : AuditAction::InvoiceDiscountApproved,
                $billing,
                $oldValues,
                [
                    ...$billing->only(['discount_amount', 'amount', 'payment_status']),
                    'discount' => $discount->only(['amount', 'approval_status', 'decision_remark']),
                    'items' => array_map(fn (BillingItem $item): array => $item->only(['id', 'discount_rate_bp', 'discount_amount', 'rounding_discount_amount', 'net_amount']), $items),
                ],
                $actor,
            );
        });
    }

    private function repriceLine(BillingItem $item, PricedLine $line): void
    {
        $item->update([
            'discount_rate_bp' => $line->discountRateBp,
            'discount_amount' => $line->discountAmount,
            'rounding_discount_amount' => $line->roundingDiscountAmount,
            'net_amount' => $line->netAmount,
        ]);
    }
}
