<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\PatientTypeOption;
use Modules\Shared\Billing\Enums\PatientTypeField;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * A patient type for the bill form: whether it may be picked (`is_active`; a disabled one is shown greyed out), the
 * fields it needs (`fields`, all required; any other patient type field is refused), whether its bill may be left
 * due, and the discount policies staff may pick from.
 *
 * Per policy: its percent per discount group; `is_custom` (the cashier types Discount (Amt) or Discount (%), sent as
 * `custom_discount_amount` or `custom_discount_rate_bp`); `reference` (type and the labels of its code and name fields)
 * when the bill must name the record the discount is given for (`discount_reference_id`, searched with
 * `GET billing/discount-references/lookup`); `requires_approval` when the discount waits for the cash in-charge.
 *
 * @property PatientTypeOption $resource
 */
final class PatientTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $patientType = $this->resource->patientType;

        return [
            'value' => $patientType->value,
            'label' => $patientType->label(),
            'is_active' => $this->resource->isActive,
            'fields' => array_map(fn (PatientTypeField $field): array => [
                'field' => $field->value,
                'label' => $field->label(),
            ], $patientType->fields()),
            'allows_due' => $patientType->allowsDue(),
            'discount_policies' => array_map(fn (DiscountPolicy $policy): array => [
                'id' => $policy->id,
                'code' => $policy->code,
                'name' => $policy->name,
                'rates' => DiscountRatesResource::make($policy->rates()->toArray()),
                'is_custom' => $policy->is_custom,
                'reference' => $policy->reference_type === null ? null : [
                    'type' => $policy->reference_type->value,
                    'code_label' => $policy->reference_type->codeLabel(),
                    'name_label' => $policy->reference_type->nameLabel(),
                ],
                'requires_approval' => $policy->approval !== null,
            ], $this->resource->discountPolicies),
        ];
    }
}
