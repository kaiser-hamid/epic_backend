<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * A patient type as the bill form offers it, with its active discount policies.
 */
final readonly class PatientTypeOption
{
    /**
     * @param  list<DiscountPolicy>  $discountPolicies
     */
    public function __construct(
        public PatientType $patientType,
        public array $discountPolicies,
    ) {}
}
