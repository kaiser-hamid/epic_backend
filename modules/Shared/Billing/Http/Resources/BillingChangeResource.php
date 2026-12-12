<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingChange;

/**
 * One entry of a bill's history: what kind of change (`kind`, with its `label`), the values before and after
 * (`details`: `{old: {...}, new: {...}}`, only what changed), the optional reason, who made it and when.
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
        ];
    }
}
