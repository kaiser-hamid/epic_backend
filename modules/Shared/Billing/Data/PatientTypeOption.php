<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * A patient type as the bill form offers it: whether it may be picked (a disabled type is shown greyed out) and its
 * active discount policies (none when disabled).
 */
final readonly class PatientTypeOption
{
    /**
     * @param  list<DiscountPolicy>  $discountPolicies
     */
    public function __construct(
        public PatientType $patientType,
        public bool $isActive,
        public array $discountPolicies,
    ) {}
}
