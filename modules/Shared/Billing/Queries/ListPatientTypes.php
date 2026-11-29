<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Support\Collection;
use Modules\Shared\Billing\Data\PatientTypeOption;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * Every patient type a bill can be raised under, in dropdown order, each with the active discount policies staff
 * may pick from (in discount table order).
 */
final class ListPatientTypes
{
    /**
     * @return list<PatientTypeOption>
     */
    public function get(): array
    {
        /** @var Collection<string, Collection<int, DiscountPolicy>> $policies */
        $policies = DiscountPolicy::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (DiscountPolicy $policy): string => $policy->patient_type->value);

        return array_map(fn (PatientType $patientType): PatientTypeOption => new PatientTypeOption(
            $patientType,
            $policies->get($patientType->value, new Collection)->values()->all(),
        ), PatientType::cases());
    }
}
