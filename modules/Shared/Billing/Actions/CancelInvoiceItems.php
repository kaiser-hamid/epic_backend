<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\CancelInvoiceItemsData;
use Modules\Shared\Billing\Data\InvoiceTotals;
use Modules\Shared\Billing\Enums\BillingItemStatus;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Exceptions\CorporateCheckupBillLocked;
use Modules\Shared\Billing\Exceptions\HealthPackageBillLocked;
use Modules\Shared\Billing\Exceptions\InvoiceDiscountPending;
use Modules\Shared\Billing\Exceptions\InvoiceIsCancelled;
use Modules\Shared\Billing\Exceptions\InvoiceTestTaken;
use Modules\Shared\Billing\Exceptions\UrgentDeliveryMismatch;
use Modules\Shared\Billing\Exceptions\UseOrderCancel;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\InvoiceCalculator;
use Modules\Shared\Billing\Services\InvoiceCancellationGate;
use Modules\Shared\Billing\Services\InvoiceLinesChangeNotifier;
use Modules\Shared\Billing\Services\UrgentDeliveryRule;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Post Order Exam Cancel: takes some lines off an issued bill with a reason and reprices it. The Cash In-charge picks
 * the lines (exams, and the needles, tubes or urgent delivery item no longer needed; nothing is cancelled for them).
 *
 * - Cancelled lines stay on the bill, marked with who, when and why; the totals cover the active lines only.
 * - The active lines keep their own policy discount (`discount_amount` less its rounding share) and the payable is
 *   floored to 10 taka again (`InvoiceCalculator::withPolicyDiscounts()`); the bill's policy amount follows.
 * - The cancel lowers the due first; what was paid past the new payable is refund due (`Billing::refundDueAmount()`),
 *   paid out by Refund Only.
 * - Refused: a cancelled bill (`INVOICE_CANCELLED`), a pending discount, the bill's own or an Exam Add's
 *   (`APPROVAL_PENDING`), a line whose test was taken (`INVOICE_TEST_TAKEN`, asked through
 *   `InvoiceCancellationGate`: a Lab exam whose tube is collected, any line of a Blood Bank bill), leaving no test or service, only needles, tubes or
 *   the urgent delivery item (`USE_ORDER_CANCEL`), and urgent
 *   lines no longer matching the urgent delivery item (`URGENT_DELIVERY_MISMATCH`: cancel it too). A line not on the
 *   bill or already cancelled is a validation error.
 *
 * The modules whose records follow the bill's lines (Lab) take the cancelled lines off their records in the same
 * transaction (`InvoiceLinesChangeNotifier`). Runs under the bill's gateway lock (`billing:{id}:gateway`) and row
 * locks; writes one `items_cancelled` row to the bill's history and one audit entry.
 */
final class CancelInvoiceItems
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly InvoiceCancellationGate $cancellationGate,
        private readonly InvoiceLinesChangeNotifier $linesChangeNotifier,
        private readonly UrgentDeliveryRule $urgentDeliveryRule,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws InvoiceIsCancelled
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     * @throws InvoiceDiscountPending
     * @throws InvoiceTestTaken
     * @throws UseOrderCancel
     * @throws UrgentDeliveryMismatch
     * @throws ValidationException
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, CancelInvoiceItemsData $data): Billing
    {
        $this->recordLock->run(
            "billing:{$billing->id}:gateway",
            fn () => DB::transaction(fn () => $this->cancel($actor, $billing->id, $data)),
            seconds: 30,
            waitSeconds: 5,
        );

        return $this->showInvoice->withHistory($billing->refresh());
    }

    /**
     * @throws InvoiceIsCancelled
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     * @throws InvoiceDiscountPending
     * @throws InvoiceTestTaken
     * @throws UseOrderCancel
     * @throws UrgentDeliveryMismatch
     * @throws ValidationException
     */
    private function cancel(User $actor, int $billingId, CancelInvoiceItemsData $data): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);
        $discount = BillingDiscount::query()->where('billing_id', $billingId)->lockForUpdate()->first();

        if ($billing->status === BillingStatus::Cancelled) {
            throw new InvoiceIsCancelled;
        }

        $billing->ensureLinesUnlocked();

        if (($discount?->isPending() ?? false) || $this->hasPendingAddition($billingId)) {
            throw new InvoiceDiscountPending;
        }

        /** @var Collection<int, BillingItem> $items */
        $items = $billing->items()->orderBy('id')->lockForUpdate()->get()
            ->load(['testItem' => fn ($query) => $query->withTrashed()]);
        $billing->setRelation('items', $items);
        $cancelled = $this->chosenLines($items, $data->itemIds);
        $this->ensureNoTestTaken($billing, $cancelled);

        $remaining = $items
            ->filter(fn (BillingItem $item): bool => $item->isActive() && ! $cancelled->contains('id', $item->id))
            ->values();
        $this->ensureStillAnOrder($remaining);

        $totals = $this->reprice($remaining);
        $oldValues = $this->amounts($billing);

        foreach ($cancelled as $item) {
            $item->update([
                'status' => BillingItemStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $data->reason,
            ]);
        }

        foreach ($remaining as $index => $item) {
            $line = $totals->lines[$index];
            $item->update([
                'discount_rate_bp' => $line->discountRateBp,
                'discount_amount' => $line->discountAmount,
                'rounding_discount_amount' => $line->roundingDiscountAmount,
                'net_amount' => $line->netAmount,
            ]);
        }

        $billing->fill([
            'subtotal_amount' => $totals->subtotalAmount,
            'discount_amount' => $totals->discountAmount,
            'amount' => $totals->amount,
        ]);
        $billing->payment_status = $billing->settledPaymentStatus();
        $billing->save();
        $this->linesChangeNotifier->cancelled($actor, $billing->id, $cancelled);
        // The policy's part: the remaining lines' extra discount (Post Order Discount) is not the policy's.
        $discount?->update(['amount' => $totals->policyDiscountAmount - $remaining->sum('extra_discount_amount')]);

        $cancelledLines = $cancelled
            ->map(fn (BillingItem $item): array => [
                'id' => $item->id,
                'code' => $item->testItem->code,
                'name' => $item->testItem->name,
                'net_amount' => $item->net_amount,
            ])
            ->values()
            ->all();
        $newValues = $this->amounts($billing);

        $billing->changes()->create([
            'branch_id' => $billing->branch_id,
            'kind' => InvoiceChangeKind::ItemsCancelled,
            'reason' => $data->reason,
            'details' => ['old' => $oldValues, 'new' => [...$newValues, 'cancelled_items' => $cancelledLines]],
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->record(
            AuditAction::InvoiceItemsCancelled,
            $billing,
            $oldValues,
            [...$newValues, 'cancelled_item_ids' => array_column($cancelledLines, 'id')],
            $actor,
        );
    }

    /**
     * Whether an Exam Add's discount on this bill still waits for the cash in-charge.
     */
    private function hasPendingAddition(int $billingId): bool
    {
        return BillingChange::query()
            ->where('billing_id', $billingId)
            ->where('approval_status', DiscountApprovalStatus::Pending)
            ->exists();
    }

    /**
     * The bill's active lines named by `$itemIds`, in bill order.
     *
     * @param  Collection<int, BillingItem>  $items
     * @param  list<int>  $itemIds
     * @return Collection<int, BillingItem>
     *
     * @throws ValidationException
     */
    private function chosenLines(Collection $items, array $itemIds): Collection
    {
        $byId = $items->keyBy('id');

        foreach ($itemIds as $index => $id) {
            $item = $byId->get($id);

            if ($item === null || ! $item->isActive()) {
                throw ValidationException::withMessages([
                    "item_ids.{$index}" => $item === null ? 'This line is not on this invoice.' : 'This line is already cancelled.',
                ]);
            }
        }

        return $items->filter(fn (BillingItem $item): bool => in_array($item->id, $itemIds, true))->values();
    }

    /**
     * A chosen line whose test was taken stops the cancel. Needs the bill's `items`.
     *
     * @param  Collection<int, BillingItem>  $cancelled
     *
     * @throws InvoiceTestTaken
     */
    private function ensureNoTestTaken(Billing $billing, Collection $cancelled): void
    {
        $taken = $this->cancellationGate->takenItemIds($billing);
        $first = $cancelled->first(fn (BillingItem $item): bool => in_array($item->id, $taken, true));

        if ($first !== null) {
            throw new InvoiceTestTaken($first->test_type);
        }
    }

    /**
     * @param  Collection<int, BillingItem>  $remaining
     *
     * @throws UseOrderCancel
     * @throws UrgentDeliveryMismatch
     */
    private function ensureStillAnOrder(Collection $remaining): void
    {
        // Needles, tubes and the urgent delivery item only support the tests; a bill of nothing else is no order.
        if (! $remaining->contains(fn (BillingItem $item): bool => ! $item->item_kind->printsOnCustomerCopyOnly())) {
            throw new UseOrderCancel;
        }

        $mismatch = $this->urgentDeliveryRule->mismatch($remaining
            ->map(fn (BillingItem $item): array => ['item' => $item->testItem, 'status' => $item->delivery_status])
            ->all());

        if ($mismatch !== null) {
            throw new UrgentDeliveryMismatch("{$mismatch} Cancel the urgent delivery item too, or keep its urgent tests.");
        }
    }

    /**
     * The active lines' totals: each keeps its policy discount, the 10-taka floor is redone over the whole bill.
     *
     * @param  Collection<int, BillingItem>  $remaining
     */
    private function reprice(Collection $remaining): InvoiceTotals
    {
        $lines = $remaining->map(fn (BillingItem $item): BillLineInput => new BillLineInput(
            testItemId: $item->test_item_id,
            quantity: $item->quantity,
            rate: $item->rate,
            kind: $item->item_kind,
            discountGroup: $item->discount_group,
            discountNotAllowed: $item->discount_not_allowed,
        ))->all();
        $policyDiscounts = $remaining
            ->map(fn (BillingItem $item): int => $item->discount_amount - $item->rounding_discount_amount)
            ->all();

        return $this->calculator->withPolicyDiscounts($lines, $policyDiscounts);
    }

    /**
     * @return array{subtotal_amount: int, discount_amount: int, amount: int, due_amount: int, refund_due_amount: int, payment_status: string}
     */
    private function amounts(Billing $billing): array
    {
        return [
            'subtotal_amount' => $billing->subtotal_amount,
            'discount_amount' => $billing->discount_amount,
            'amount' => $billing->amount,
            'due_amount' => $billing->dueAmount(),
            'refund_due_amount' => $billing->refundDueAmount(),
            'payment_status' => $billing->payment_status->value,
        ];
    }
}
