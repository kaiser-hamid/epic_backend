<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\PatientTypeOption;
use Modules\Shared\Billing\Enums\PatientTypeField;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * A patient type for the bill form: the fields it needs (`fields`, all required; any other patient type field is
 * refused), labelled for the type, whether its bill may be left due, and the discount policies staff may pick from
 * with their percent per discount group.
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
            'fields' => array_map(fn (PatientTypeField $field): array => [
                'field' => $field->value,
                'label' => $patientType->fieldLabel($field),
            ], $patientType->fields()),
            'allows_due' => $patientType->allowsDue(),
            'discount_policies' => array_map(fn (DiscountPolicy $policy): array => [
                'id' => $policy->id,
                'code' => $policy->code,
                'name' => $policy->name,
                'rates' => DiscountRatesResource::make($policy->rates()->toArray()),
            ], $this->resource->discountPolicies),
        ];
    }
}
