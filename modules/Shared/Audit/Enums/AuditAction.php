<?php

namespace Modules\Shared\Audit\Enums;

enum AuditAction: string
{
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case AccountLocked = 'auth.locked';
    case Logout = 'auth.logout';
    case PasswordChanged = 'auth.password_changed';
    case SessionRevoked = 'auth.session_revoked';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserActivated = 'user.activated';
    case UserDeactivated = 'user.deactivated';
    case UserPasswordReset = 'user.password_reset';
    case UserUnlocked = 'user.unlocked';
    case UserForcedLogout = 'user.force_logout';
    case UserBranchPermissionsSynced = 'user.branch_permissions_synced';
    case SuperAdminGranted = 'user.super_admin_granted';
    case SuperAdminRevoked = 'user.super_admin_revoked';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case BranchCreated = 'branch.created';
    case BranchUpdated = 'branch.updated';
    case PatientRegistered = 'patient.registered';
    case PatientUpdated = 'patient.updated';
    case DoctorCreated = 'doctor.created';
    case InvoiceCreated = 'billing.invoice_created';
    case InvoiceCancelled = 'billing.invoice_cancelled';
    case InvoiceItemsCancelled = 'billing.items_cancelled';
    case InvoiceItemsAdded = 'billing.items_added';
    case InvoiceItemAdditionApproved = 'billing.item_addition_approved';
    case InvoiceItemAdditionRejected = 'billing.item_addition_rejected';
    case InvoiceDiscountApproved = 'billing.invoice_discount_approved';
    case InvoiceDiscountRejected = 'billing.invoice_discount_rejected';
    /** Post Order Discount: the extra discount on top of the bill's policy was set. */
    case InvoiceDiscountChanged = 'billing.invoice_discount_changed';
    case InvoiceReferralChanged = 'billing.invoice_referral_changed';
    /** Order Update: remarks, the marketing staff reference or proxy exam names changed. */
    case InvoiceUpdated = 'billing.invoice_updated';
    case InvoiceDueCollected = 'billing.due_collected';
    /** Refund Only: money paid back on a bill. */
    case InvoiceRefunded = 'billing.refunded';
    case DiscountReferenceCreated = 'discount_reference.created';
    case DiscountReferenceUpdated = 'discount_reference.updated';
    case DiscountReferenceDeleted = 'discount_reference.deleted';
    case HealthPackageCreated = 'health_package.created';
    case HealthPackageUpdated = 'health_package.updated';
    /** Marketing > Corporate Checkups: a company's exam group added or edited. */
    case CorporateCheckupGroupCreated = 'corporate_checkup_group.created';
    case CorporateCheckupGroupUpdated = 'corporate_checkup_group.updated';
    /** Marketing > Corporate Checkups: a company's employee added, edited, deleted or imported from a sheet. */
    case CorporateEmployeeCreated = 'corporate_employee.created';
    case CorporateEmployeeUpdated = 'corporate_employee.updated';
    case CorporateEmployeeDeleted = 'corporate_employee.deleted';
    case CorporateEmployeesImported = 'corporate_employee.imported';
    /** Marketing > Discount Policies: a policy's rates or status changed. */
    case DiscountPolicyUpdated = 'discount_policy.updated';
    case TestItemCreated = 'test_item.created';
    case TestItemUpdated = 'test_item.updated';
    /** Diagnostic System > Configuration > Exams > Additional Settings: an exam's sample, report or collection setup. */
    case TestItemSettingsUpdated = 'test_item.settings_updated';
    case SampleTypeCreated = 'sample_type.created';
    case SampleTypeUpdated = 'sample_type.updated';
    case ReportGroupCreated = 'report_group.created';
    case ReportGroupUpdated = 'report_group.updated';
    case DepartmentCreated = 'department.created';
    case DepartmentUpdated = 'department.updated';
    /** Miscellaneous > Barcode & Label: a GoDEX label design added, edited or deleted. */
    case BarcodeLabelCreated = 'barcode_label.created';
    case BarcodeLabelUpdated = 'barcode_label.updated';
    case BarcodeLabelDeleted = 'barcode_label.deleted';
}
