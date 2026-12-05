<?php

namespace Modules\Shared\Billing\Enums;

/**
 * A list a discount policy checks its code against ("Need backend check"): the bill takes a code, the name comes
 * from the list (`sh_discount_members`), and both are kept on the bill for the discount reports. The marketing team
 * keeps the lists.
 */
enum DiscountMemberList: string
{
    case Staff = 'staff';
    case Lab = 'lab';
    case SpecialDoctor = 'special_doctor';
    case Thesis = 'thesis';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'EHCL Employees',
            self::Lab => 'Labs',
            self::SpecialDoctor => 'Special Doctors & Medical Wards',
            self::Thesis => 'Thesis',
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
            self::SpecialDoctor => 'Doctor / Ward Code',
            self::Thesis => 'Thesis Code',
        };
    }

    /**
     * The label of the name field on the bill form (filled from the list).
     */
    public function nameLabel(): string
    {
        return match ($this) {
            self::Staff => 'Employee Name',
            self::Lab => 'Lab Name',
            self::SpecialDoctor => 'Doctor / Ward Name',
            self::Thesis => 'Name',
        };
    }
}
