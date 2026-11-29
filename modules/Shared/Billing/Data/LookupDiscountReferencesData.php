<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PatientType;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * `?patient_type=&search=` of the discount reference picker: the bill's patient type and part of a code or name.
 */
#[MapName(SnakeCaseMapper::class)]
final class LookupDiscountReferencesData extends Data
{
    public function __construct(
        public PatientType $patientType,
        #[Max(100)]
        public string $search,
    ) {}
}
