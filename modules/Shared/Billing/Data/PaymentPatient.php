<?php

namespace Modules\Shared\Billing\Data;

/**
 * The patient as the payment page shows them. `ageLabel` is the age on the bill's date (see AgeLabel).
 */
final readonly class PaymentPatient
{
    public function __construct(
        public string $patientNo,
        public string $name,
        public ?string $ageLabel,
        public ?string $gender,
        public ?string $phone,
    ) {}
}
