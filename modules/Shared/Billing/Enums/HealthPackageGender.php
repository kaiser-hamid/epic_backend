<?php

namespace Modules\Shared\Billing\Enums;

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
}
