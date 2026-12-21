<?php

namespace Modules\Shared\Billing\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\AddInvoiceItemsData;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\PricedItemAddition;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Enums\BillingItemStatus;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Exceptions\CorporateCheckupBillLocked;
use Modules\Shared\Billing\Exceptions\DueNotAllowed;
use Modules\Shared\Billing\Exceptions\HealthPackageBillLocked;
use Modules\Shared\Billing\Exceptions\InvoiceIsCancelled;
use Modules\Shared\Billing\Exceptions\PaymentExceedsDue;
use Modules\Shared\Billing\Exceptions\UrgentDeliveryMismatch;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\CollectionItemsResolver;
use Modules\Shared\Billing\Services\InfantRule;
use Modules\Shared\Billing\Services\InvoiceItemAdditionPricer;
use Modules\Shared\Billing\Services\InvoiceLinesChangeNotifier;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Post Order Exam Add: puts exams on an issued bill (`InvoiceItemAdditionPricer`) and takes the cash paid for them.
 *
 * - The new lines are marked with the change that added them (`added_in_change_id`); the existing lines are kept
 *   as they are, and the new lines take the cut that floors the bill to 10 taka.
 * - Needles and tubes come from Add Vacuette for the new exams only (`COLLECTION_ITEMS_MISMATCH` otherwise).
 * - On a bill whose discount policy needs no approval, the new lines take the bill's discount, final. On one that
 *   needs approval they take General Patient's rates, and that discount is pending on the change (`approval_status`,
 *   `requested_discount_amount`) for the cash in-charge (Exam Add approvals); the totals already
 *   include it. The change's `details.discount_name` names the policy the new lines were discounted at.
 * - `paid_amount`, in cash or by Other Payment (more than 0, with its provider and transaction id), is at most the new
 *   due (`PAYMENT_EXCEEDS_DUE`) and is recorded as a `due_collection` payment linked to the change; a patient type that
 *   allows no due must pay it all (`DUE_NOT_ALLOWED`).
 * - Refused: a cancelled bill (`INVOICE_CANCELLED`), urgent lines not matching the urgent delivery item
 *   (`URGENT_DELIVERY_MISMATCH`).
 *
 * Runs under the bill's gateway lock and row locks; writes one `items_added` row to the bill's history and one audit
 * entry. Resubmitting the same `idempotency_key` returns the bill without adding the exams again.
 */
final class AddInvoiceItems
{
    public function __construct(
        private readonly InvoiceItemAdditionPricer $pricer,
        private readonly CollectionItemsResolver $collectionItems,
        private readonly InfantRule $infantRule,
        private readonly AuditLogger $auditLogger,
        private readonly InvoiceLinesChangeNotifier $linesChangeNotifier,
        private readonly ShowInvoice $showInvoice,
        private readonly IdempotencyGuard $idempotency,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws InvoiceIsCancelled
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     * @throws UrgentDeliveryMismatch
     * @throws CollectionItemsMismatch
     * @throws PaymentExceedsDue
     * @throws DueNotAllowed
     * @throws ValidationException
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing, AddInvoiceItemsData $data): Billing
    {
        $changeId = $this->idempotency->once(
            'sh.billing.item.add',
            $actor->id,
            $data->idempotencyKey,
            ['billing_id' => $billing->id, ...Arr::except($data->toArray(), ['idempotency_key'])],
            fn (): int => $this->recordLock->run(
                "billing:{$billing->id}:gateway",
                fn (): int => DB::transaction(fn (): int => $this->add($actor, $billing->id, $data)),
                seconds: 30,
                waitSeconds: 5,
            ),
        );

        return $this->showInvoice->withHistory($billing->refresh())->markAddedChange($changeId);
    }

    /**
     * @return int the change's id
     *
     * @throws InvoiceIsCancelled
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     * @throws UrgentDeliveryMismatch
     * @throws CollectionItemsMismatch
     * @throws PaymentExceedsDue
     * @throws DueNotAllowed
     * @throws ValidationException
     */
    private function add(User $actor, int $billingId, AddInvoiceItemsData $data): int
    {
        $saved = BillingChange::query()
            ->where('billing_id', $billingId)
            ->where('kind', InvoiceChangeKind::ItemsAdded)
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

        $billing->setRelation('discount', $discount);
        $billing->setRelation('items', $billing->items()->orderBy('id')->lockForUpdate()->get()
            ->load(['testItem' => fn ($query) => $query->withTrashed()]));

        $priced = $this->pricer->price($billing, $data->items);
        $this->ensureBillable($billing, $priced);

        $bill = $priced->billAmounts();
        $newAmount = $bill->amount;
        $newDue = $newAmount - $billing->paid_amount;

        if ($data->paidAmount > max(0, $newDue)) {
            throw new PaymentExceedsDue(max(0, $newDue));
        }

        if ($data->paymentMethod === PaymentMethod::Other && $data->paidAmount === 0) {
            throw ValidationException::withMessages(['paid_amount' => 'Enter the amount paid by Other Payment.']);
        }

        if ($data->paidAmount < $newDue && ! $billing->patient_type->allowsDue()) {
            throw new DueNotAllowed;
        }

        $oldValues = $this->amounts($billing);
        $change = $billing->changes()->create([
            'branch_id' => $billing->branch_id,
            'kind' => InvoiceChangeKind::ItemsAdded,
            'reason' => $this->clean($data->reason),
            'details' => ['idempotency_key' => $data->idempotencyKey, 'discount_name' => $priced->discountName, 'old' => $oldValues],
            'created_by' => $actor->id,
            'approval_status' => $priced->requiresApproval ? DiscountApprovalStatus::Pending : null,
            'requested_discount_amount' => $priced->requiresApproval ? $priced->requestedDiscountAmount : null,
        ]);

        $added = $this->saveLines($billing, $change, $priced);
        $this->linesChangeNotifier->added($actor, $billing, $billing->items()->where('added_in_change_id', $change->id)->orderBy('id')->get());

        $billing->fill([
            'subtotal_amount' => $bill->subtotalAmount,
            'discount_amount' => $bill->discountAmount,
            'amount' => $newAmount,
            'paid_amount' => $billing->paid_amount + $data->paidAmount,
        ]);

        if ($data->paidAmount > 0) {
            $payment = $billing->recordPayment(BillingPaymentKind::DueCollection, $data->paymentMethod, $data->paidAmount, $actor, [
                'remarks' => 'Exam Add',
                'idempotency_key' => $data->idempotencyKey,
                'billing_change_id' => $change->id,
                'provider' => $data->paymentProvider,
                'transaction_id' => $data->transactionId,
            ]);
        }

        $billing->payment_status = $billing->settledPaymentStatus();
        $billing->save();
        $discount?->update(['amount' => $bill->policyDiscountAmount]);

        $newValues = [...$this->amounts($billing), 'paid_now' => $data->paidAmount, 'added_items' => $added];
        $change->update(['details' => [...$change->details, 'new' => $newValues]]);

        $this->auditLogger->record(
            AuditAction::InvoiceItemsAdded,
            $billing,
            $oldValues,
            [
                ...$newValues,
                'change_id' => $change->id,
                'payment_id' => isset($payment) ? $payment->id : null,
                'payment_method' => $data->paymentMethod,
                'payment_provider' => $data->paymentProvider,
                'transaction_id' => $data->transactionId,
                'approval_status' => $change->approval_status?->value,
            ],
            $actor,
        );

        return $change->id;
    }

    /**
     * @throws UrgentDeliveryMismatch
     * @throws CollectionItemsMismatch
     */
    private function ensureBillable(Billing $billing, PricedItemAddition $priced): void
    {
        if ($priced->urgentDeliveryMismatch !== null) {
            throw new UrgentDeliveryMismatch($priced->urgentDeliveryMismatch);
        }

        $lines = array_map(
            fn (BillLineInput $line): array => ['item' => $priced->testItems[$line->testItemId], 'quantity' => $line->quantity],
            $priced->newLines,
        );

        if (! $this->collectionItems->matches($lines, $this->forInfant($billing))) {
            throw new CollectionItemsMismatch;
        }
    }

    private function forInfant(Billing $billing): bool
    {
        $patient = $billing->patient;

        return $patient !== null && $this->infantRule->applies($patient->age_years, $patient->date_of_birth, CarbonImmutable::today());
    }

    /**
     * Saves the new lines; the existing ones are kept as they are.
     *
     * @return list<array{id: int, code: string, name: string, net_amount: int}>
     */
    private function saveLines(Billing $billing, BillingChange $change, PricedItemAddition $priced): array
    {
        return array_map(function (PricedLine $line) use ($billing, $change, $priced): array {
            $testItem = $priced->testItems[$line->testItemId];
            $delivery = $priced->deliveries[$line->testItemId];
            $item = $billing->items()->create([
                'test_item_id' => $line->testItemId,
                'test_type' => $testItem->testType(),
                'item_kind' => $line->kind,
                'opens_record' => $testItem->opensRecord(),
                'discount_group' => $line->discountGroup,
                'discount_not_allowed' => $line->discountNotAllowed,
                'delivery_status' => $delivery->status,
                'delivery_at' => $delivery->deliveryAt,
                'quantity' => $line->quantity,
                'rate' => $line->rate,
                'amount' => $line->amount,
                'discount_rate_bp' => $line->discountRateBp,
                'discount_amount' => $line->discountAmount,
                'rounding_discount_amount' => $line->roundingDiscountAmount,
                'net_amount' => $line->netAmount,
                'status' => BillingItemStatus::Active,
                'added_in_change_id' => $change->id,
            ]);

            return ['id' => $item->id, 'code' => $testItem->code, 'name' => $testItem->name, 'net_amount' => $line->netAmount];
        }, $priced->addedLines());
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

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
