<?php

namespace Modules\Shared\Rbac\Enums;

use Modules\Shared\Rbac\Contracts\PermissionDefinition;

enum SharedPermission: string implements PermissionDefinition
{
    case UserView = 'sh.user.view';
    case UserCreate = 'sh.user.create';
    case UserUpdate = 'sh.user.update';
    case UserDeactivate = 'sh.user.deactivate';
    case UserResetPassword = 'sh.user.reset_password';
    case UserUnlock = 'sh.user.unlock';
    case UserForceLogout = 'sh.user.force_logout';
    case UserAssignPermissions = 'sh.user.assign_permissions';
    case RoleView = 'sh.role.view';
    case RoleManage = 'sh.role.manage';
    case PatientView = 'sh.patient.view';
    case PatientCreate = 'sh.patient.create';
    case BillingView = 'sh.billing.view';
    case BillingCreate = 'sh.billing.create';
    case BillingPrint = 'sh.billing.print';
    case BillingCancel = 'sh.billing.cancel';
    case BillingDiscountApproveStaff = 'sh.billing.discount.approve.staff';
    case BillingDiscountApproveSisterConcern = 'sh.billing.discount.approve.sister_concern';
    case BillingDiscountApproveVendor = 'sh.billing.discount.approve.vendor';
    case BillingDiscountApproveRequested = 'sh.billing.discount.approve.requested';
    case BillingDiscountApproveKnownCustomer = 'sh.billing.discount.approve.known_customer';
    case DoctorCreate = 'sh.doctor.create';
    case SmsLogView = 'sh.sms_log.view';
    case DiscountReferenceView = 'sh.discount_reference.view';
    case DiscountReferenceManage = 'sh.discount_reference.manage';

    /**
     * Shared code serves four screens: billing (with patient registration, which happens on the bill),
     * user & permission administration, the Config menu (Marketing: the discount reference lists) and the
     * Miscellaneous menu (the SMS log).
     */
    public function module(): string
    {
        return match (true) {
            $this->isBilling() => 'billing',
            $this->isConfig() => 'config',
            $this->isMiscellaneous() => 'misc',
            default => 'access',
        };
    }

    public function moduleLabel(): string
    {
        return match (true) {
            $this->isBilling() => 'Billing',
            $this->isConfig() => 'Config',
            $this->isMiscellaneous() => 'Miscellaneous',
            default => 'User & Permission',
        };
    }

    public function moduleOrder(): int
    {
        return match (true) {
            $this->isBilling() => 20,
            $this->isConfig() => 80,
            $this->isMiscellaneous() => 90,
            default => 30,
        };
    }

    public function isOptionalModule(): bool
    {
        return false;
    }

    private function isBilling(): bool
    {
        return match ($this) {
            self::PatientView, self::PatientCreate, self::BillingView, self::BillingCreate, self::BillingPrint, self::BillingCancel, self::DoctorCreate,
            self::BillingDiscountApproveStaff, self::BillingDiscountApproveSisterConcern, self::BillingDiscountApproveVendor,
            self::BillingDiscountApproveRequested, self::BillingDiscountApproveKnownCustomer => true,
            default => false,
        };
    }

    private function isConfig(): bool
    {
        return match ($this) {
            self::DiscountReferenceView, self::DiscountReferenceManage => true,
            default => false,
        };
    }

    private function isMiscellaneous(): bool
    {
        return $this === self::SmsLogView;
    }

    public function group(): string
    {
        return match ($this) {
            self::RoleView, self::RoleManage => 'Roles',
            self::PatientView, self::PatientCreate => 'Patients',
            self::BillingView, self::BillingCreate, self::BillingPrint, self::BillingCancel => 'Billing',
            self::BillingDiscountApproveStaff, self::BillingDiscountApproveSisterConcern, self::BillingDiscountApproveVendor,
            self::BillingDiscountApproveRequested, self::BillingDiscountApproveKnownCustomer => 'Discount approval',
            self::DoctorCreate => 'Doctors',
            self::SmsLogView => 'SMS',
            self::DiscountReferenceView, self::DiscountReferenceManage => 'Marketing',
            default => 'Users',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::UserView => 'View users and their branch permissions',
            self::UserCreate => 'Create users',
            self::UserUpdate => 'Edit user details',
            self::UserDeactivate => 'Activate or deactivate users',
            self::UserResetPassword => 'Reset a user\'s password',
            self::UserUnlock => 'Unlock a locked account',
            self::UserForceLogout => 'Log a user out of all sessions',
            self::UserAssignPermissions => 'Assign branch permissions to users',
            self::RoleView => 'View roles and the permission catalog',
            self::RoleManage => 'Create, edit and delete roles',
            self::PatientView => 'Search and view patients',
            self::PatientCreate => 'Register patients',
            self::BillingView => 'View the branch\'s invoices',
            self::BillingCreate => 'Create invoices, registering a new patient on the bill if needed',
            self::BillingPrint => 'Print and reprint the branch\'s invoices (a reprint needs a reason)',
            self::BillingCancel => 'Cancel the branch\'s unpaid invoices (a reason is required)',
            self::DoctorCreate => 'Add referring doctors (anyone who creates bills may also add one from the bill)',
            self::SmsLogView => 'View the branch\'s SMS log (sent and failed texts)',
            self::DiscountReferenceView => 'View the marketing lists (corporates, labs, vendors, sister concerns, directors & shareholders, special doctors & wards)',
            self::DiscountReferenceManage => 'Add, edit, activate, deactivate and delete entries of the marketing lists',
            self::BillingDiscountApproveStaff => 'Approve, change or reject Staff/Family/Relatives discounts on the branch\'s invoices',
            self::BillingDiscountApproveSisterConcern => 'Approve, change or reject Epic Sister Concern discounts on the branch\'s invoices',
            self::BillingDiscountApproveVendor => 'Approve, change or reject Epic Vendors & Service Provider discounts on the branch\'s invoices',
            self::BillingDiscountApproveRequested => 'Approve, change or reject Requested Discounts on the branch\'s invoices',
            self::BillingDiscountApproveKnownCustomer => 'Approve, change or reject Known Customer / VIP / Political Figure discounts on the branch\'s invoices',
        };
    }
}
