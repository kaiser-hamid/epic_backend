<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Enums\InvoiceAction;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Patient\Http\Resources\PatientResource;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * A bill. `test_types` lists the distinct test types of its lines (a bill may mix them; sent with `items`).
 * Money is integer paisa: `subtotal_amount` − `discount_amount` = `amount` (payable, floored to 10 taka; the
 * cut-off is part of the line discounts). Each item says whether it is ready after the bill's `delivery_at`.
 * `patient_type` with its fields (`hn_card_no`…, null when the type does not use them). `discount` is the policy
 * snapshot the bill applied (its rate per discount group), or null. `paid_amount` was paid at the counter and
 * `due_amount` = `amount` − `paid_amount`. `delivery_at` is null only on bills saved before it existed.
 * `payment_method` (`cash`, `online`) and `payment_status` (`PaymentStatus`); `gateway_transaction_no` once an
 * online payment arrived. `allowed_actions` (`InvoiceAction` values) are the buttons the bill form shows.
 * `cancellation` (when, why and by whom; `cancelled_by` only on the single bill) is null unless the bill was cancelled.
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
            'hn_card_no' => $this->hn_card_no,
            'discount_reference' => $this->discount_reference_code === null ? null : [
                'code' => $this->discount_reference_code,
                'name' => $this->discount_reference_name,
            ],
            'corporate_patient_id' => $this->corporate_patient_id,
            'discount_employee' => $this->whenLoaded('discountEmployee', fn () => $this->discountEmployee === null ? null : [
                'id' => $this->discountEmployee->id,
                'employee_id' => $this->discountEmployee->employee_id,
                'name' => $this->discountEmployee->name,
            ]),
            'discount_doctor' => $this->whenLoaded('discountDoctor', fn () => $this->discountDoctor === null ? null : [
                'id' => $this->discountDoctor->id,
                'code' => $this->discountDoctor->code,
                'name' => $this->discountDoctor->name,
            ]),
            'discount' => $this->whenLoaded('discount', fn () => $this->discount === null ? null : [
                'discount_policy_id' => $this->discount->discount_policy_id,
                'name' => $this->discount->name,
                'rates' => DiscountRatesResource::make($this->discount->rates),
                'amount' => $this->discount->amount,
            ]),
            'subtotal_amount' => $this->subtotal_amount,
            'discount_amount' => $this->discount_amount,
            'amount' => $this->amount,
            'paid_amount' => $this->paid_amount,
            'due_amount' => $this->dueAmount(),
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'gateway_transaction_no' => $this->gateway_transaction_no,
            'allowed_actions' => array_map(fn (InvoiceAction $action): string => $action->value, $this->allowedActions()),
            'billed_at' => $this->billed_at->toIso8601String(),
            'delivery_at' => $this->delivery_at?->toIso8601String(),
            'patient' => PatientResource::make($this->whenLoaded('patient')),
            'referral' => InvoiceReferralResource::make($this->whenLoaded('referral')),
            'items' => $this->whenLoaded('items', fn () => $this->items
                ->map(fn (BillingItem $item): InvoiceItemResource => new InvoiceItemResource($item, $this->delivery_at))
                ->values()),
            'created_by' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
