<?php

namespace Modules\Shared\Billing\Enums;

use Modules\Shared\Rbac\Enums\SharedPermission;

/**
 * Which approval a discount policy needs ("Need approval"). The bill is saved with the discount pending; the cash
 * in-charge holding the matching permission in the bill's branch then approves it (as is or changed) or rejects it.
 */
enum DiscountApproval: string
{
    case Staff = 'staff';
    case SisterConcern = 'sister_concern';
    case Vendor = 'vendor';
    case Requested = 'requested';
    case KnownCustomer = 'known_customer';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Staff/Family/Relatives',
            self::SisterConcern => 'Epic Sister Concern',
            self::Vendor => 'Epic Vendors & Service Provider',
            self::Requested => 'Requested Discount',
            self::KnownCustomer => 'Known Customer / VIP / Political Figure',
        };
    }

    public function permission(): SharedPermission
    {
        return match ($this) {
            self::Staff => SharedPermission::BillingDiscountApproveStaff,
            self::SisterConcern => SharedPermission::BillingDiscountApproveSisterConcern,
            self::Vendor => SharedPermission::BillingDiscountApproveVendor,
            self::Requested => SharedPermission::BillingDiscountApproveRequested,
            self::KnownCustomer => SharedPermission::BillingDiscountApproveKnownCustomer,
        };
    }
}
