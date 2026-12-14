<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * One Exam Add on the Discount approvals list: the bill (invoice no, patient, the policy the new exams were discounted
 * at as `discount_name`, and its money), the exams it added with their discount, what was asked and decided, and while pending the `limits` an approval may use (`base_amount` for a
 * typed %, `max_amount`).
 *
 * @mixin BillingChange
 */
final class ItemAdditionApprovalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $billing = $this->billing;

        return [
            'id' => $this->id,
            'invoice' => [
                'id' => $billing->id,
                'invoice_no' => $billing->invoice_no,
                'status' => $billing->status->value,
                'patient' => $billing->patient === null ? null : [
                    'name' => $billing->patient->name,
                    'patient_no' => $billing->patient->patient_no,
                    'phone' => $billing->patient->phone,
                ],
                'discount_name' => $this->details['discount_name'] ?? $billing->discount?->name,
                'amount' => $billing->amount,
                'paid_amount' => $billing->paid_amount,
                'due_amount' => $billing->dueAmount(),
            ],
            'items' => $this->addedItems->map(fn (BillingItem $item): array => [
                'id' => $item->id,
                'code' => $item->testItem->code,
                'name' => $item->testItem->name,
                'status' => $item->status->value,
                'amount' => $item->amount,
                'discount_amount' => $item->discount_amount,
                'net_amount' => $item->net_amount,
            ])->values()->all(),
            'reason' => $this->reason,
            'status' => $this->approval_status?->value,
            'requested_amount' => $this->requested_discount_amount,
            'approved_amount' => $this->approved_discount_amount,
            'limits' => $this->isPending() ? $billing->additionDiscountLimits($this->id) : null,
            'decided_by' => $this->decider === null ? null : ['id' => $this->decider->id, 'name' => $this->decider->name],
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_remark' => $this->decision_remark,
            'created_by' => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
