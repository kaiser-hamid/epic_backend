<?php

namespace Modules\Shared\Rbac\Enums;

use Modules\Shared\Rbac\Contracts\RoleTemplateDefinition;

/**
 * Default Billing, User & Permission, Diagnostic System and Marketing role templates, created once by `permissions:sync`; admins may then
 * edit or delete them.
 */
enum SharedRoleTemplate: string implements RoleTemplateDefinition
{
    case Cashier = 'Cashier';
    case CashInCharge = 'Cash in-charge';
    case BillingViewer = 'Billing viewer';
    case UserAdmin = 'User admin';
    case PermissionAdmin = 'Permission admin';
    case Marketing = 'Marketing';
    case CatalogAdmin = 'Catalog admin';

    public function description(): string
    {
        return match ($this) {
            self::Cashier => 'Register patients, create and print bills, collect dues, pay refunds and see the refunded list',
            self::CashInCharge => 'View the branch\'s bills, approve, change or reject their discounts, update issued bills (Order Update), cancel them (Order Cancel) or some of their exams (Exam Cancel), collect dues, pay refunds and see the refunded list',
            self::BillingViewer => 'View the branch\'s bills',
            self::UserAdmin => 'Create and manage staff accounts',
            self::PermissionAdmin => 'Assign branch permissions and manage role templates',
            self::Marketing => 'Keep the discount reference lists, discount policies and corporate pre-health checkups under Marketing',
            self::CatalogAdmin => 'Keep the test items and departments under Diagnostic System > Configuration',
        };
    }

    /**
     * @return list<SharedPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Cashier => [
                SharedPermission::BillingView, SharedPermission::BillingCreate, SharedPermission::BillingPrint, SharedPermission::BillingDueCollect, SharedPermission::BillingRefund,
                SharedPermission::BillingRefundDueView, SharedPermission::BillingRefundDoneView, SharedPermission::BillingItemAdd, SharedPermission::BillingReferralChange,
                SharedPermission::PatientView, SharedPermission::PatientCreate,
            ],
            self::CashInCharge => [
                SharedPermission::BillingView, SharedPermission::BillingDiscountApproveStaff, SharedPermission::BillingDiscountApproveSisterConcern,
                SharedPermission::BillingDiscountApproveVendor, SharedPermission::BillingDiscountApproveRequested,
                SharedPermission::BillingUpdate, SharedPermission::BillingDueCollect, SharedPermission::BillingRefund, SharedPermission::BillingRefundDueView,
                SharedPermission::BillingRefundDoneView, SharedPermission::BillingCancel, SharedPermission::BillingItemCancel,
                SharedPermission::BillingItemAdd, SharedPermission::BillingItemAddApprove, SharedPermission::BillingDiscountChange,
                SharedPermission::BillingReferralChange, SharedPermission::PatientView, SharedPermission::PatientUpdate,
            ],
            self::BillingViewer => [SharedPermission::BillingView],
            self::UserAdmin => [
                SharedPermission::UserView, SharedPermission::UserCreate, SharedPermission::UserUpdate, SharedPermission::UserDeactivate,
                SharedPermission::UserResetPassword, SharedPermission::UserUnlock, SharedPermission::UserForceLogout,
            ],
            self::PermissionAdmin => [SharedPermission::UserView, SharedPermission::UserAssignPermissions, SharedPermission::RoleView, SharedPermission::RoleManage],
            self::Marketing => [
                SharedPermission::DiscountReferenceView, SharedPermission::DiscountReferenceManage,
                SharedPermission::DiscountPolicyView, SharedPermission::DiscountPolicyManage,
                SharedPermission::CorporateCheckupView, SharedPermission::CorporateCheckupManage,
            ],
            self::CatalogAdmin => [
                SharedPermission::TestItemView, SharedPermission::TestItemCreate, SharedPermission::TestItemUpdate,
                SharedPermission::DepartmentView, SharedPermission::DepartmentCreate, SharedPermission::DepartmentUpdate,
            ],
        };
    }
}
