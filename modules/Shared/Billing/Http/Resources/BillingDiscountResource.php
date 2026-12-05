<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingDiscount;

/**
 * The discount policy a bill applied: its snapshot (name, rate per discount group; `custom_percent` when the cashier
 * typed a %), `amount` (the policy's part of the bill's discount now in force, paisa), the listed code and name
 * (`member`, when the policy has a list), and its approval: `approval_status` (`not_required`, `pending`,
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
            'member' => $this->member_list === null ? null : [
                'list' => $this->member_list->value,
                'code_label' => $this->member_list->codeLabel(),
                'name_label' => $this->member_list->nameLabel(),
                'code' => $this->member_code,
                'name' => $this->member_name,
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
