<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingChange;

/**
 * One entry of a bill's history: what kind of change (`kind`, with its `label`), the values before and after
 * (`details`: `{old: {...}, new: {...}}`, only what changed), the optional reason, who made it and when. An Exam Add
 * whose new lines' discount needs approval also has `approval` (status, requested and approved amount, the decision).
 *
 * @mixin BillingChange
 */
final class BillingChangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'label' => $this->kind->label(),
            'reason' => $this->reason,
            'details' => $this->details,
            'created_by' => $this->whenLoaded('creator', fn (): array => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'approval' => $this->approval_status === null ? null : [
                'status' => $this->approval_status->value,
                'requested_amount' => $this->requested_discount_amount,
                'approved_amount' => $this->approved_discount_amount,
                'decided_by' => $this->whenLoaded('decider', fn (): ?array => $this->decider === null ? null : ['id' => $this->decider->id, 'name' => $this->decider->name]),
                'decided_at' => $this->decided_at?->toIso8601String(),
                'decision_remark' => $this->decision_remark,
            ],
        ];
    }
}
