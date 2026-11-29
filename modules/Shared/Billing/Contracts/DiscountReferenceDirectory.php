<?php

namespace Modules\Shared\Billing\Contracts;

use Modules\Shared\Billing\Data\DiscountReference;
use Modules\Shared\Billing\Enums\PatientType;

/**
 * The discount references a patient type picks from (`PatientTypeField::DiscountReference`). Each type has its own
 * list; a type that picks none has an empty one.
 */
interface DiscountReferenceDirectory
{
    /**
     * Those whose code or name contains the search, an exact code match first.
     *
     * @return list<DiscountReference>
     */
    public function search(PatientType $patientType, string $search): array;

    /**
     * The reference with this code (case-insensitive) on the type's list, or null.
     */
    public function find(PatientType $patientType, string $code): ?DiscountReference;
}
