<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * A row of Marketing > Discount Policies: its rate per discount group (percent, 0 = not discounted, table order) and
 * status, the two things edited there. `is_custom`: no rates (the cashier types the discount on the bill).
 * `is_default` marks General Patient, which stays active.
 *
 * @property DiscountPolicy $resource
 */
final class DiscountPolicyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $policy = $this->resource;

        return [
            'id' => $policy->id,
            'code' => $policy->code,
            'name' => $policy->name,
            'patient_type' => ['value' => $policy->patient_type->value, 'label' => $policy->patient_type->label()],
            'rates' => DiscountRatesResource::make($policy->rates()->toArray()),
            'is_custom' => $policy->is_custom,
            'is_active' => $policy->is_active,
            'is_default' => $policy->code === DiscountPolicy::GENERAL,
            'updated_at' => $policy->updated_at?->toIso8601String(),
        ];
    }
}
