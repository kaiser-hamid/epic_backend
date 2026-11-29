<?php

namespace Modules\Shared\Billing\Enums;

/**
 * A bill field shown only for some patient types (`PatientType::fields()`, all required). The value is the request
 * key and the `sh_billing` column.
 *
 * - `hn_card_no`: the HN card shown by an HN Card patient.
 * - `discount_reference_code`: whom a Corporate, Director, Sister Concern or Vendor patient's discount comes through
 *   (the company, the director or shareholder, the sister concern, the vendor), picked from
 *   `GET /api/billing/discount-references/lookup`. Its name is snapshotted on the bill.
 * - `corporate_patient_id`: the employee's ID on their corporate card.
 * - `discount_employee_id`: the staff member whose discount a Staff/Family/Relatives patient uses (for the discount
 *   report); not the cashier.
 * - `discount_doctor_id`: the doctor whose discount a Doctors patient uses.
 */
enum PatientTypeField: string
{
    case HnCardNo = 'hn_card_no';
    case DiscountReference = 'discount_reference_code';
    case CorporatePatientId = 'corporate_patient_id';
    case DiscountEmployee = 'discount_employee_id';
    case DiscountDoctor = 'discount_doctor_id';

    public function label(): string
    {
        return match ($this) {
            self::HnCardNo => 'Card Number',
            self::DiscountReference => 'Discount Reference',
            self::CorporatePatientId => 'Patient ID',
            self::DiscountEmployee => 'Discount Reference Employee',
            self::DiscountDoctor => 'Discount Reference Doctor',
        };
    }
}
