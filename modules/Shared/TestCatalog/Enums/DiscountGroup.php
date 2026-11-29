<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * The column of the discount table (`docs/discount/epic_discount_policy.csv`) a test item is discounted under:
 * each discount policy has one rate per group. Set per item, because Pathology Regular and Special share
 * departments.
 */
enum DiscountGroup: string
{
    case PathologyRegular = 'pathology_regular';
    case PathologySpecial = 'pathology_special';
    case Imaging = 'imaging';
    case CtMri = 'ct_mri';
    case Vaccination = 'vaccination';
    case Physiotherapy = 'physiotherapy';
    case Daycare = 'daycare';
    case BloodBank = 'blood_bank';
    case Outsourcing = 'outsourcing';

    public function label(): string
    {
        return match ($this) {
            self::PathologyRegular => 'Pathology Regular',
            self::PathologySpecial => 'Pathology Special',
            self::Imaging => 'Imaging',
            self::CtMri => 'MRI & CT Scan',
            self::Vaccination => 'Vaccination',
            self::Physiotherapy => 'Physiotherapy',
            self::Daycare => 'Daycare',
            self::BloodBank => 'Blood Bank',
            self::Outsourcing => 'Outsourcing',
        };
    }

    /**
     * The discount policy column holding this group's rate, in basis points.
     */
    public function rateColumn(): string
    {
        return "{$this->value}_bp";
    }
}
