<?php

namespace Modules\Shared\Billing\Enums;

use LogicException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;

/**
 * Who a discount policy is given for (the discount reference): the bill picks one record from its table and links
 * to it polymorphically (`sh_billing.discount_reference_type` / `_id`, the morph alias), so the discount reports can
 * group bills by it. Staff/Family/Relatives policies reference staff accounts (`users`); every other type is a list
 * the marketing team keeps under Config > Marketing (`slug()` is its URL segment): corporates, labs (Lab to Lab),
 * vendors, sister concerns, directors & shareholders, special doctors & medical wards. Policies without one take no
 * reference.
 */
enum DiscountReferenceType: string
{
    case Staff = 'staff';
    case Corporate = 'corporate';
    case Lab = 'lab';
    case Vendor = 'vendor';
    case SisterConcern = 'sister_concern';
    case DirectorShareholder = 'director_shareholder';
    case SpecialDoctorWard = 'special_doctor_ward';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'EHCL Employees',
            self::Corporate => 'Corporates',
            self::Lab => 'Labs',
            self::Vendor => 'EPIC Vendors',
            self::SisterConcern => 'EPIC Sister Concerns',
            self::DirectorShareholder => 'Directors & Shareholders',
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
            self::Corporate => 'Corporate Code',
            self::Lab => 'Lab Code',
            self::Vendor => 'Vendor Code',
            self::SisterConcern => 'Sister Concern Code',
            self::DirectorShareholder => 'Director / Shareholder Code',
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
            self::Corporate => 'Corporate Name',
            self::Lab => 'Lab Name',
            self::Vendor => 'Vendor Name',
            self::SisterConcern => 'Sister Concern Name',
            self::DirectorShareholder => 'Director / Shareholder Name',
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
            self::Corporate => 'sh.corporate',
            self::Lab => 'sh.lab',
            self::Vendor => 'sh.vendor',
            self::SisterConcern => 'sh.sister_concern',
            self::DirectorShareholder => 'sh.director_shareholder',
            self::SpecialDoctorWard => 'sh.special_doctor_ward',
        };
    }

    /**
     * The three letters a Config > Marketing list's generated codes start with (`COR0001`, `DiscountReferenceCode`).
     *
     * @throws LogicException for Staff, whose code is the employee id
     */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Staff => throw new LogicException('Staff accounts are not a marketing list.'),
            self::Corporate => 'COR',
            self::Lab => 'LAB',
            self::Vendor => 'VEN',
            self::SisterConcern => 'SCN',
            self::DirectorShareholder => 'DSH',
            self::SpecialDoctorWard => 'SDW',
        };
    }

    /**
     * The model of a Config > Marketing list (every type but Staff, whose records are the staff accounts).
     *
     * @return class-string<Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard>
     *
     * @throws LogicException for Staff
     */
    public function listModelClass(): string
    {
        return match ($this) {
            self::Staff => throw new LogicException('Staff accounts are not a marketing list.'),
            self::Corporate => Corporate::class,
            self::Lab => Lab::class,
            self::Vendor => Vendor::class,
            self::SisterConcern => SisterConcern::class,
            self::DirectorShareholder => DirectorShareholder::class,
            self::SpecialDoctorWard => SpecialDoctorWard::class,
        };
    }

    /**
     * The enum of the list's `kind` column; null when the list has no kinds.
     *
     * @return class-string<DirectorShareholderKind|SpecialDoctorWardKind>|null
     */
    public function kindEnum(): ?string
    {
        return match ($this) {
            self::DirectorShareholder => DirectorShareholderKind::class,
            self::SpecialDoctorWard => SpecialDoctorWardKind::class,
            default => null,
        };
    }

    /**
     * The list's URL segment under Config > Marketing (`/api/marketing/{slug}`); null for staff accounts, which are
     * kept under User & Permission.
     */
    public function slug(): ?string
    {
        return match ($this) {
            self::Staff => null,
            self::Corporate => 'corporates',
            self::Lab => 'labs',
            self::Vendor => 'vendors',
            self::SisterConcern => 'sister-concerns',
            self::DirectorShareholder => 'director-shareholders',
            self::SpecialDoctorWard => 'special-doctor-wards',
        };
    }

    /**
     * The marketing list with this URL segment; null when there is none.
     */
    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $type) {
            if ($type->slug() === $slug) {
                return $type;
            }
        }

        return null;
    }
}
