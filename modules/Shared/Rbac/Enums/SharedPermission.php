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
    case DoctorCreate = 'sh.doctor.create';
    case SmsLogView = 'sh.sms_log.view';

    /**
     * Shared code serves three screens: billing (with patient registration, which happens on the bill),
     * user & permission administration, and the Miscellaneous menu (the SMS log).
     */
    public function module(): string
    {
        return match (true) {
            $this->isBilling() => 'billing',
            $this->isMiscellaneous() => 'misc',
            default => 'access',
        };
    }

    public function moduleLabel(): string
    {
        return match (true) {
            $this->isBilling() => 'Billing',
            $this->isMiscellaneous() => 'Miscellaneous',
            default => 'User & Permission',
        };
    }

    public function moduleOrder(): int
    {
        return match (true) {
            $this->isBilling() => 20,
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
            self::PatientView, self::PatientCreate, self::BillingView, self::BillingCreate, self::BillingPrint, self::BillingCancel, self::DoctorCreate => true,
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
            self::DoctorCreate => 'Doctors',
            self::SmsLogView => 'SMS',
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
        };
    }
}
