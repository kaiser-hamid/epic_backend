<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Chosen on every bill, as on the counter dropdown. It decides the discount policies the bill may use (each policy
 * belongs to one type), the extra fields the bill needs, and whether the bill may be left due.
 *
 * An enum rather than a table: the list is fixed by company policy and the code branches on it. The rates, which
 * do change, live in `sh_discount_policies`.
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
        };
    }

    /**
     * Fields the bill must carry under this type; any other patient type field is refused.
     *
     * @return list<PatientTypeField>
     */
    public function fields(): array
    {
        return match ($this) {
            self::General => [],
            self::HnCard => [PatientTypeField::HnCardNo],
            self::Staff => [PatientTypeField::DiscountEmployee],
            self::Corporate => [PatientTypeField::DiscountReference, PatientTypeField::CorporatePatientId],
            self::Director, self::SisterConcern, self::Vendor => [PatientTypeField::DiscountReference],
            self::Doctor => [PatientTypeField::DiscountDoctor],
        };
    }

    /**
     * The field's label under this type: the discount reference is named after what it is (a corporate, a vendor).
     */
    public function fieldLabel(PatientTypeField $field): string
    {
        if ($field !== PatientTypeField::DiscountReference) {
            return $field->label();
        }

        return match ($this) {
            self::Corporate => 'Corporate',
            self::Director => 'Director / Shareholder',
            self::SisterConcern => 'Sister Concern',
            self::Vendor => 'Vendor / Service Provider',
            default => $field->label(),
        };
    }

    /**
     * Whether the bill may be saved with part of the payable unpaid. Corporate employees pay in full.
     */
    public function allowsDue(): bool
    {
        return $this !== self::Corporate;
    }
}
