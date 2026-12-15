<?php

namespace Modules\Shared\Billing\Enums;

use Modules\Shared\Patient\Enums\Gender;

/**
 * Who a health package is for: men, women or both. A package bill offers only the packages for the patient's gender.
 */
enum HealthPackageGender: string
{
    case Male = 'male';
    case Female = 'female';
    case Both = 'both';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Whether a patient of this gender may be billed the package: a Both package suits everyone, a Male or Female one
     * only a patient recorded as such (not one recorded as Other or with no gender).
     */
    public function suits(?Gender $gender): bool
    {
        return $this === self::Both || $gender?->value === $this->value;
    }

    /**
     * The packages a patient of this gender may be billed.
     *
     * @return list<self>
     */
    public static function suiting(?Gender $gender): array
    {
        return array_values(array_filter(self::cases(), fn (self $packageGender): bool => $packageGender->suits($gender)));
    }
}
