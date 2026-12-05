<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Who a discount policy is given for (the discount reference): the bill picks one record from its table and links
 * to it polymorphically (`sh_billing.discount_reference_type` / `_id`, the morph alias), so the discount reports can
 * group bills by staff member, lab, or special doctor / ward. Staff/Family/Relatives policies reference staff accounts
 * (`users`), Lab to Lab a lab (`sh_labs`), Special Doctor & Ward a special doctor or medical ward
 * (`sh_special_doctor_wards`). Policies without one take no reference.
 */
enum DiscountReferenceType: string
{
    case Staff = 'staff';
    case Lab = 'lab';
    case SpecialDoctorWard = 'special_doctor_ward';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'EHCL Employees',
            self::Lab => 'Labs',
            self::SpecialDoctorWard => 'Special Doctors & Medical Wards',
        };
    }

    /**
     * The label of the code field on the bill form.
     */
    public function codeLabel(): string
    {
        return match ($this) {
            self::Staff => 'Employee Code',
            self::Lab => 'Lab Code',
            self::SpecialDoctorWard => 'Doctor / Ward Code',
        };
    }

    /**
     * The label of the name field on the bill form.
     */
    public function nameLabel(): string
    {
        return match ($this) {
            self::Staff => 'Employee Name',
            self::Lab => 'Lab Name',
            self::SpecialDoctorWard => 'Doctor / Ward Name',
        };
    }

    /**
     * The morph alias stored in `sh_billing.discount_reference_type`.
     */
    public function morphAlias(): string
    {
        return match ($this) {
            self::Staff => 'sh.user',
            self::Lab => 'sh.lab',
            self::SpecialDoctorWard => 'sh.special_doctor_ward',
        };
    }
}
