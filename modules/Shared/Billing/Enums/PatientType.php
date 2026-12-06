<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Chosen on every bill, as on the counter dropdown. It decides the discount policies the bill may use (each policy
 * belongs to one type), the extra fields the bill needs, and whether the bill may be left due.
 *
 * An enum because the code branches on it. Whether a type is offered, and its place in the dropdown, live in
 * `sh_patient_types` (`PatientTypeSetting`); the rates, which change, in `sh_discount_policies`. A policy may name
 * the record the discount is given for (`DiscountReferenceType`: a staff member, corporate, lab, vendor, sister
 * concern, director or shareholder, special doctor or ward); patients of the other types (Doctors) show an ID card
 * the cashier checks by hand.
 */
enum PatientType: string
{
    case General = 'general';
    case HnCard = 'hn_card';
    case Staff = 'staff';
    case Corporate = 'corporate';
    case Director = 'director';
    case Doctor = 'doctor';
    case SisterConcern = 'sister_concern';
    case Vendor = 'vendor';
    case LabToLab = 'lab_to_lab';
    case SpecialDoctor = 'special_doctor';
    case KnownCustomer = 'known_customer';
    case HospitalStaff = 'hospital_staff';

    public function label(): string
    {
        return match ($this) {
            self::General => 'General Patient',
            self::HnCard => 'HN Card Patient',
            self::Staff => 'Staff/Family/Relatives',
            self::Corporate => 'Corporate Patient',
            self::Director => 'Director & Shareholder / Family / Relatives',
            self::Doctor => 'Doctors',
            self::SisterConcern => 'Epic Sister Concern',
            self::Vendor => 'Epic Vendors & Service Provider',
            self::LabToLab => 'Lab to Lab',
            self::SpecialDoctor => 'Special Doctor & Medical Ward',
            self::KnownCustomer => 'Known Customer / VIP / Political Figure',
            self::HospitalStaff => 'Hospital Staff',
        };
    }

    /**
     * Fields the bill must carry under this type; any other patient type field is refused.
     *
     * @return list<PatientTypeField>
     */
    public function fields(): array
    {
        return $this === self::HnCard ? [PatientTypeField::HnCardNo] : [];
    }

    /**
     * Whether the bill may be saved with part of the payable unpaid. Corporate employees pay in full.
     */
    public function allowsDue(): bool
    {
        return $this !== self::Corporate;
    }
}
