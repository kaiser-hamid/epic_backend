<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What a row of `sh_special_doctor_wards` is: a special doctor or a medical ward.
 */
enum SpecialDoctorWardKind: string
{
    case Doctor = 'doctor';
    case Ward = 'ward';

    public function label(): string
    {
        return match ($this) {
            self::Doctor => 'Special Doctor',
            self::Ward => 'Medical Ward',
        };
    }
}
