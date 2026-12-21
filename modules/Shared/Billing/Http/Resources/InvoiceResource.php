<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Enums\InvoiceAction;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Patient\Http\Resources\PatientResource;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * A bill. `test_types` lists the distinct test types of its active lines (a bill may mix them; sent with `items`).
 * `taken_test_types` (single bill, active only, else null) are those with a test already taken, so Cancel is refused;
 * `taken_item_ids` (the same) are the lines whose test was taken, which Exam Cancel refuses. `items` include lines Exam Cancel took off (`status` `cancelled`), totals don't.
 * Money is integer paisa: `subtotal_amount` − `discount_amount` = `amount` (payable, floored to 10 taka; the
 * cut-off is part of the line discounts). Each item says whether it is ready after the bill's `delivery_at`.
 * `patient_type` with its field (`hn_card_no`, null when the type does not use it). `health_package` (`id`, `name` as
 * it was when billed) on a Health Package Entry bill, else null; its exams and price are locked. `discount` is the policy the
 * bill applied (`BillingDiscountResource`: rates, member, approval), or null; while it waits for approval (sent with
 * `items`), `discount_limits` gives `base_amount` (a % is a share of it) and `max_amount` (the largest discount
 * allowed) for the approve dialog. `paid_amount` was paid and `due_amount` = `amount` − `paid_amount` (never below 0;
 * 0 on a cancelled bill); `refund_due_amount` is what the patient is owed back (all that was paid on a cancelled bill,
 * less what was refunded); `refunded_amount` (with `payments`) is what Refund Only paid back. `remarks` is the
 * cashier's note. `delivery_at` is null only on bills saved
 * before it existed. `document_urls` (single bill only) are the public URLs of the prescription photos in the order
 * they were taken, built from the `files` disk's config; empty on bills saved before Capture Prescription.
 * `payment_method` (`cash`, `other`: its provider and transaction id are on the payment) and `payment_status`
 * (`paid`, `due`). `allowed_actions` (`InvoiceAction` values) are the buttons the bill form shows; approve and
 * reject the discount only to staff who may decide it.
 * `cancellation` (when, why and by whom; `cancelled_by` only on the single bill) is null unless the bill was cancelled.
 * `extra_discount_amount` (with `items`) is the extra discount given on top of the policy (Post Order Discount), part of
 * `discount_amount`; `discount_change_id` names the Post Order Discount change just saved, for its print.
 * `changes` (post-order forms only) is the bill's history, newest first (`BillingChangeResource`).
 * `payments` (post-order forms and the refund list) is the payment ledger, oldest first (`BillingPaymentResource`).
 *
 * @mixin Billing
 */
final class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'branch_id' => $this->branch_id,
            'test_types' => $this->whenLoaded('items', fn (): array => array_map(
                fn (TestType $testType): string => $testType->value,
                $this->testTypes(),
            )),
            'status' => $this->status->value,
            'added_change_id' => $this->when($this->addedChangeId() !== null, fn (): ?int => $this->addedChangeId()),
            'discount_change_id' => $this->when($this->discountChangeId() !== null, fn (): ?int => $this->discountChangeId()),
            'taken_test_types' => $this->takenTestTypes() === null ? null : array_map(
                fn (TestType $testType): string => $testType->value,
                $this->takenTestTypes(),
            ),
            'taken_item_ids' => $this->takenItemIds(),
            'cancellation' => $this->cancelled_at === null ? null : [
                'cancelled_at' => $this->cancelled_at->toIso8601String(),
                'reason' => $this->cancellation_reason,
                'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller === null ? null : [
                    'id' => $this->canceller->id,
                    'name' => $this->canceller->name,
                ]),
            ],
            'patient_type' => [
                'value' => $this->patient_type->value,
                'label' => $this->patient_type->label(),
            ],
            'health_package' => $this->health_package_id === null ? null : [
                'id' => $this->health_package_id,
                'name' => $this->health_package_name,
            ],
            'corporate_checkup' => $this->corporate_employee_id === null ? null : [
                'corporate_id' => $this->corporate_id,
                'corporate_name' => $this->corporate_name,
                'corporate_employee_id' => $this->corporate_employee_id,
            ],
            'hn_card_no' => $this->hn_card_no,
            'remarks' => $this->remarks,
            'document_urls' => $this->whenLoaded('documents', fn (): array => $this->documents
                ->map(fn (StoredFile $file): string => $file->url())
                ->values()
                ->all()),
            'discount' => $this->whenLoaded('discount', fn () => $this->discount === null ? null : BillingDiscountResource::make($this->discount)),
            'discount_limits' => $this->when(
                $this->relationLoaded('discount') && $this->relationLoaded('items') && $this->hasPendingDiscount(),
                fn (): array => $this->discountLimits(),
            ),
            'subtotal_amount' => $this->subtotal_amount,
            'discount_amount' => $this->discount_amount,
            'extra_discount_amount' => $this->whenLoaded('items', fn (): int => $this->extraDiscountAmount()),
            'amount' => $this->amount,
            'paid_amount' => $this->paid_amount,
            'due_amount' => $this->dueAmount(),
            'refund_due_amount' => $this->refundDueAmount(),
            'refunded_amount' => $this->whenLoaded('payments', fn (): int => $this->refundedAmount()),
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'allowed_actions' => array_map(fn (InvoiceAction $action): string => $action->value, [
                ...$this->allowedActions(),
                ...$this->discountActions($request),
            ]),
            'billed_at' => $this->billed_at->toIso8601String(),
            'delivery_at' => $this->delivery_at?->toIso8601String(),
            'patient' => PatientResource::make($this->whenLoaded('patient')),
            'referral' => InvoiceReferralResource::make($this->whenLoaded('referral')),
            'items' => $this->whenLoaded('items', fn () => $this->items
                ->map(fn (BillingItem $item): InvoiceItemResource => new InvoiceItemResource($item, $this->delivery_at))
                ->values()),
            'created_by' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'changes' => BillingChangeResource::collection($this->whenLoaded('changes')),
            'payments' => BillingPaymentResource::collection($this->whenLoaded('payments')),
        ];
    }

    /**
     * Approve / Reject the discount: while it waits (sent with `discount`), for staff who may decide it.
     *
     * @return list<InvoiceAction>
     */
    private function discountActions(Request $request): array
    {
        $user = $request->user();

        if (! $this->relationLoaded('discount') || ! $this->hasPendingDiscount() || $user === null || $user->cannot('decideDiscount', $this->resource)) {
            return [];
        }

        return [InvoiceAction::ApproveDiscount, InvoiceAction::RejectDiscount];
    }
}
