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
    case PatientUpdate = 'sh.patient.update';
    case BillingView = 'sh.billing.view';
    case BillingCreate = 'sh.billing.create';
    case BillingPrint = 'sh.billing.print';
    case BillingCancel = 'sh.billing.cancel';
    case BillingItemCancel = 'sh.billing.item.cancel';
    case BillingItemAdd = 'sh.billing.item.add';
    case BillingItemAddApprove = 'sh.billing.item.add.approve';
    case BillingDiscountChange = 'sh.billing.discount.change';
    case BillingReferralChange = 'sh.billing.referral.change';
    case BillingUpdate = 'sh.billing.update';
    case BillingDueCollect = 'sh.billing.due.collect';
    case BillingRefund = 'sh.billing.refund';
    case BillingRefundDueView = 'sh.billing.refund.due.view';
    case BillingRefundDoneView = 'sh.billing.refund.done.view';
    case BillingDiscountApproveStaff = 'sh.billing.discount.approve.staff';
    case BillingDiscountApproveSisterConcern = 'sh.billing.discount.approve.sister_concern';
    case BillingDiscountApproveVendor = 'sh.billing.discount.approve.vendor';
    case BillingDiscountApproveRequested = 'sh.billing.discount.approve.requested';
    case DoctorCreate = 'sh.doctor.create';
    case SmsLogView = 'sh.sms_log.view';
    case DiscountReferenceView = 'sh.discount_reference.view';
    case DiscountReferenceManage = 'sh.discount_reference.manage';
    case HealthPackageView = 'sh.health_package.view';
    case HealthPackageManage = 'sh.health_package.manage';
    case CorporateCheckupView = 'sh.corporate_checkup.view';
    case CorporateCheckupManage = 'sh.corporate_checkup.manage';
    case DiscountPolicyView = 'sh.discount_policy.view';
    case DiscountPolicyManage = 'sh.discount_policy.manage';
    case BarcodeLabelView = 'sh.barcode_label.view';
    case BarcodeLabelManage = 'sh.barcode_label.manage';
    case TestItemView = 'sh.test_item.view';
    case TestItemCreate = 'sh.test_item.create';
    case TestItemUpdate = 'sh.test_item.update';
    case DepartmentView = 'sh.department.view';
    case DepartmentCreate = 'sh.department.create';
    case DepartmentUpdate = 'sh.department.update';

    /**
     * Shared code serves five screens: billing (with patient registration, which happens on the bill),
     * user & permission administration, the Diagnostic System menu (Configuration: the test catalog's test items
     * and departments), the Config menu (Marketing: the discount reference lists, the health packages, the corporate checkups and the discount policies) and the Miscellaneous menu (the
     * SMS log, the barcode and label designs).
     */
    public function module(): string
    {
        return match (true) {
            $this->isBilling() => 'billing',
            $this->isDiagnostic() => 'diagnostic',
            $this->isConfig() => 'config',
            $this->isMiscellaneous() => 'misc',
            default => 'access',
        };
    }

    public function moduleLabel(): string
    {
        return match (true) {
            $this->isBilling() => 'Billing',
            $this->isDiagnostic() => 'Diagnostic System',
            $this->isConfig() => 'Config',
            $this->isMiscellaneous() => 'Miscellaneous',
            default => 'User & Permission',
        };
    }

    public function moduleOrder(): int
    {
        return match (true) {
            $this->isBilling() => 20,
            $this->isDiagnostic() => 40,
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
            self::PatientView, self::PatientCreate, self::PatientUpdate, self::BillingView, self::BillingCreate, self::BillingPrint, self::BillingCancel, self::BillingItemCancel, self::BillingItemAdd, self::BillingItemAddApprove, self::BillingDiscountChange, self::BillingReferralChange, self::DoctorCreate,
            self::BillingUpdate, self::BillingDueCollect, self::BillingRefund, self::BillingRefundDueView, self::BillingRefundDoneView, self::BillingDiscountApproveStaff, self::BillingDiscountApproveSisterConcern, self::BillingDiscountApproveVendor,
            self::BillingDiscountApproveRequested => true,
            default => false,
        };
    }

    private function isDiagnostic(): bool
    {
        return match ($this) {
            self::TestItemView, self::TestItemCreate, self::TestItemUpdate,
            self::DepartmentView, self::DepartmentCreate, self::DepartmentUpdate => true,
            default => false,
        };
    }

    private function isConfig(): bool
    {
        return match ($this) {
            self::DiscountReferenceView, self::DiscountReferenceManage, self::HealthPackageView, self::HealthPackageManage,
            self::CorporateCheckupView, self::CorporateCheckupManage, self::DiscountPolicyView, self::DiscountPolicyManage => true,
            default => false,
        };
    }

    private function isMiscellaneous(): bool
    {
        return match ($this) {
            self::SmsLogView, self::BarcodeLabelView, self::BarcodeLabelManage => true,
            default => false,
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::RoleView, self::RoleManage => 'Roles',
            self::PatientView, self::PatientCreate, self::PatientUpdate => 'Patients',
            self::BillingView, self::BillingCreate, self::BillingPrint => 'Billing',
            self::BillingUpdate, self::BillingDueCollect, self::BillingRefund, self::BillingRefundDueView, self::BillingRefundDoneView, self::BillingCancel, self::BillingItemCancel, self::BillingItemAdd, self::BillingItemAddApprove, self::BillingDiscountChange, self::BillingReferralChange => 'Post-order changes',
            self::BillingDiscountApproveStaff, self::BillingDiscountApproveSisterConcern, self::BillingDiscountApproveVendor,
            self::BillingDiscountApproveRequested => 'Discount approval',
            self::DoctorCreate => 'Doctors',
            self::SmsLogView => 'SMS',
            self::DiscountReferenceView, self::DiscountReferenceManage => 'Marketing',
            self::HealthPackageView, self::HealthPackageManage => 'Health packages',
            self::CorporateCheckupView, self::CorporateCheckupManage => 'Corporate checkups',
            self::DiscountPolicyView, self::DiscountPolicyManage => 'Discount policies',
            self::BarcodeLabelView, self::BarcodeLabelManage => 'Barcode & Label',
            self::TestItemView, self::TestItemCreate, self::TestItemUpdate => 'Test items',
            self::DepartmentView, self::DepartmentCreate, self::DepartmentUpdate => 'Departments',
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
            self::PatientUpdate => 'Patient Demography: correct a patient\'s details (not the patient no)',
            self::BillingView => 'View the branch\'s invoices',
            self::BillingCreate => 'Create invoices, registering a new patient on the bill if needed',
            self::BillingPrint => 'Print and reprint the branch\'s invoices (a reprint needs a reason)',
            self::BillingCancel => 'Order Cancel: cancel the branch\'s invoices, paid or not (a reason is required); what was paid becomes refund due',
            self::BillingItemAdd => 'Exam Add: add exams to the branch\'s invoices at the bill\'s discount and take cash for them; a discount that needs approval waits for the cash in-charge',
            self::BillingItemAddApprove => 'Approve or reject the discount on exams added to the branch\'s invoices (Exam Add approvals)',
            self::BillingDiscountChange => 'Post Order Discount: give an extra discount (amount or % of the bill) on top of an invoice\'s policy, with a reason; it closes the bill\'s pending Exam Add discounts as approved',
            self::BillingItemCancel => 'Exam Cancel: take exams (and their needles, tubes or urgent delivery item) off the branch\'s invoices with a reason; the bill is repriced and what was overpaid becomes refund due',
            self::BillingDueCollect => 'Due Collection: take an invoice\'s due in cash at the counter',
            self::BillingRefund => 'Refund Only: pay back an invoice\'s refund due in cash at the counter (a reason is required)',
            self::BillingRefundDueView => 'Refunded list, Refund due tab: view the branch\'s invoices owing the patient money back',
            self::BillingRefundDoneView => 'Refunded list, Refunded tab: view the branch\'s invoices with a refund paid',
            self::BillingReferralChange => 'Referral Change: change an invoice\'s referring doctor (or self referral) and second doctor, with a reason',
            self::BillingUpdate => 'Order Update: change an invoice\'s remarks, marketing staff reference and exam display (proxy) names',
            self::DoctorCreate => 'Add referring doctors (anyone who creates bills may also add one from the bill)',
            self::SmsLogView => 'View the branch\'s SMS log (sent and failed texts)',
            self::DiscountReferenceView => 'View the marketing lists (corporates, labs, vendors, sister concerns, directors & shareholders, special doctors & wards)',
            self::DiscountReferenceManage => 'Add, edit, activate, deactivate and delete entries of the marketing lists',
            self::HealthPackageView => 'View the health packages (their exams, vacuettes, price and discount at today\'s rates)',
            self::HealthPackageManage => 'Add, edit, activate and deactivate health packages',
            self::CorporateCheckupView => 'View the corporate pre-health checkup companies, their exam groups and employees',
            self::CorporateCheckupManage => 'Add and edit corporate checkup companies and exam groups; add, edit, import and delete their employees',
            self::DiscountPolicyView => 'View the discount policies (their rate per discount group and status)',
            self::DiscountPolicyManage => 'Edit the discount policies\' rates and status (new bills only)',
            self::BarcodeLabelView => 'View the barcode and label designs of the label printers',
            self::BarcodeLabelManage => 'Add, edit and delete barcode and label designs (an edit changes the next print in every branch)',
            self::TestItemView => 'View the test catalog\'s test items (exams, consumables, urgent delivery items, services)',
            self::TestItemCreate => 'Add test items to the test catalog',
            self::TestItemUpdate => 'Edit, activate and deactivate test items (rate, delivery hours, collection settings…)',
            self::DepartmentView => 'View the test catalog\'s departments',
            self::DepartmentCreate => 'Add departments to the test catalog',
            self::DepartmentUpdate => 'Edit, activate and deactivate departments',
            self::BillingDiscountApproveStaff => 'Approve, change or reject Staff/Family/Relatives discounts on the branch\'s invoices',
            self::BillingDiscountApproveSisterConcern => 'Approve, change or reject Epic Sister Concern discounts on the branch\'s invoices',
            self::BillingDiscountApproveVendor => 'Approve, change or reject Epic Vendors & Service Provider discounts on the branch\'s invoices',
            self::BillingDiscountApproveRequested => 'Approve, change or reject Requested Discounts on the branch\'s invoices',
        };
    }
}
