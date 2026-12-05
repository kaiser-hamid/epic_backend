<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingDiscount;

/**
 * The discount policy a bill applied: its snapshot (name, rate per discount group; `custom_percent` when the cashier
 * typed a %), `amount` (the policy's part of the bill's discount now in force, paisa), the record it was given for
 * (`reference`: type, field labels, the bill's `id` of it, code and name as billed; when the policy has one), and its approval: `approval_status` (`not_required`, `pending`,
 * `approved`, `rejected`), the `requested_amount` the cashier saved, the `approved_amount`, and who decided, when,
 * with what remark. `decided_by` needs `discount.decider` loaded.
 *
 * @mixin BillingDiscount
 */
final class BillingDiscountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'discount_policy_id' => $this->discount_policy_id,
            'name' => $this->name,
            'rates' => DiscountRatesResource::make($this->rates),
            'custom_percent' => $this->custom_rate_bp === null ? null : $this->custom_rate_bp / 100,
            'amount' => $this->amount,
            'reference' => $this->reference_type === null ? null : [
                'type' => $this->reference_type->value,
                'code_label' => $this->reference_type->codeLabel(),
                'name_label' => $this->reference_type->nameLabel(),
                'code' => $this->reference_code,
                'name' => $this->reference_name,
            ],
            'approval' => $this->approval?->value,
            'approval_status' => $this->approval_status->value,
            'requested_amount' => $this->requested_amount,
            'approved_amount' => $this->approved_amount,
            'decided_by' => $this->whenLoaded('decider', fn () => $this->decider === null ? null : [
                'id' => $this->decider->id,
                'name' => $this->decider->name,
            ]),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_remark' => $this->decision_remark,
        ];
    }
}
