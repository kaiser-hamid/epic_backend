<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\Auth\Http\Controllers\AuthenticatedSessionController;
use Modules\Shared\Auth\Http\Controllers\LoginBranchController;
use Modules\Shared\Auth\Http\Controllers\PasswordController;
use Modules\Shared\Auth\Http\Controllers\SessionController;
use Modules\Shared\Auth\Http\Controllers\StaffController;
use Modules\Shared\Auth\Http\Controllers\UserAccountController;
use Modules\Shared\Auth\Http\Controllers\UserController;
use Modules\Shared\Billing\Http\Controllers\CorporateCheckupCompanyController;
use Modules\Shared\Billing\Http\Controllers\CorporateCheckupGroupController;
use Modules\Shared\Billing\Http\Controllers\CorporateCheckupInvoiceController;
use Modules\Shared\Billing\Http\Controllers\CorporateEmployeeController;
use Modules\Shared\Billing\Http\Controllers\DiscountPolicyController;
use Modules\Shared\Billing\Http\Controllers\DiscountReferenceController;
use Modules\Shared\Billing\Http\Controllers\DiscountReferenceListController;
use Modules\Shared\Billing\Http\Controllers\HealthPackageController;
use Modules\Shared\Billing\Http\Controllers\HealthPackageInvoiceController;
use Modules\Shared\Billing\Http\Controllers\InvoiceCancellationController;
use Modules\Shared\Billing\Http\Controllers\InvoiceController;
use Modules\Shared\Billing\Http\Controllers\InvoiceDiscountChangeController;
use Modules\Shared\Billing\Http\Controllers\InvoiceDiscountController;
use Modules\Shared\Billing\Http\Controllers\InvoiceDueController;
use Modules\Shared\Billing\Http\Controllers\InvoiceItemAdditionController;
use Modules\Shared\Billing\Http\Controllers\InvoiceItemCancellationController;
use Modules\Shared\Billing\Http\Controllers\InvoiceReferralController;
use Modules\Shared\Billing\Http\Controllers\InvoiceRefundController;
use Modules\Shared\Billing\Http\Controllers\InvoiceUpdateController;
use Modules\Shared\Billing\Http\Controllers\ItemAdditionApprovalController;
use Modules\Shared\Billing\Http\Controllers\PatientTypeController;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Http\Controllers\BranchController;
use Modules\Shared\Branch\Http\Controllers\BranchOptionController;
use Modules\Shared\Doctor\Http\Controllers\DoctorController;
use Modules\Shared\Doctor\Http\Controllers\DoctorDepartmentOptionController;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Notification\Http\Controllers\SmsLogController;
use Modules\Shared\Patient\Http\Controllers\PatientController;
use Modules\Shared\Printing\Http\Controllers\BarcodeLabelController;
use Modules\Shared\Rbac\Http\Controllers\PermissionController;
use Modules\Shared\Rbac\Http\Controllers\RoleController;
use Modules\Shared\Rbac\Http\Controllers\UserAccessController;
use Modules\Shared\Rbac\Http\Controllers\UserBranchPermissionController;
use Modules\Shared\TestCatalog\Http\Controllers\ConsumableController;
use Modules\Shared\TestCatalog\Http\Controllers\DepartmentController;
use Modules\Shared\TestCatalog\Http\Controllers\ExamSettingsController;
use Modules\Shared\TestCatalog\Http\Controllers\ReportGroupController;
use Modules\Shared\TestCatalog\Http\Controllers\SampleTypeController;
use Modules\Shared\TestCatalog\Http\Controllers\TestItemCatalogController;
use Modules\Shared\TestCatalog\Http\Controllers\TestItemController;
use Modules\Shared\TestCatalog\Http\Controllers\UrgentDeliveryItemController;

/*
| `erp.auth` = signed in + active account + active branch session. `erp.password-changed` additionally
| blocks accounts that still have to replace an admin-set password. Permission checks use `can:` and are
| evaluated in the session's branch.
*/

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('login-branches', LoginBranchController::class)->middleware('throttle:login-branches')->name('login-branches');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login');

    Route::middleware('erp.auth')->group(function (): void {
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('me', [AuthenticatedSessionController::class, 'show'])->name('me');
        Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:password')->name('password');

        Route::middleware('erp.password-changed')->group(function (): void {
            Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
            Route::delete('sessions', [SessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
            Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
        });
    });
});

Route::prefix('access')->name('access.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('users', [UserController::class, 'index'])->middleware('can:sh.user.view')->name('users.index');
    Route::post('users', [UserController::class, 'store'])->middleware('can:sh.user.create')->name('users.store');
    Route::get('users/{user}', [UserController::class, 'show'])->middleware('can:sh.user.view')->name('users.show');
    Route::patch('users/{user}', [UserController::class, 'update'])->middleware('can:sh.user.update')->name('users.update');

    Route::post('users/{user}/activate', [UserAccountController::class, 'activate'])->middleware('can:sh.user.deactivate')->name('users.activate');
    Route::post('users/{user}/deactivate', [UserAccountController::class, 'deactivate'])->middleware('can:sh.user.deactivate')->name('users.deactivate');
    Route::post('users/{user}/reset-password', [UserAccountController::class, 'resetPassword'])->middleware('can:sh.user.reset_password')->name('users.reset-password');
    Route::post('users/{user}/unlock', [UserAccountController::class, 'unlock'])->middleware('can:sh.user.unlock')->name('users.unlock');
    Route::post('users/{user}/logout', [UserAccountController::class, 'forceLogout'])->middleware('can:sh.user.force_logout')->name('users.logout');

    Route::get('users/{user}/branch-permissions', [UserBranchPermissionController::class, 'index'])->middleware('can:sh.user.view')->name('users.branch-permissions.index');
    Route::put('users/{user}/branches/{branch}/permissions', [UserBranchPermissionController::class, 'update'])->middleware('can:sh.user.assign_permissions')->name('users.branch-permissions.update');

    Route::get('branch-options', BranchOptionController::class)->middleware('can:sh.user.assign_permissions')->name('branch-options.index');
    Route::get('user-access', UserAccessController::class)->middleware('can:sh.user.assign_permissions')->name('user-access.index');
    Route::get('role-options', [RoleController::class, 'index'])->middleware('can:sh.user.view')->name('role-options.index');
    Route::get('permission-options', PermissionController::class)->middleware('can:sh.user.view')->name('permission-options.index');

    Route::get('permissions', PermissionController::class)->middleware('can:sh.role.view')->name('permissions.index');

    Route::get('roles', [RoleController::class, 'index'])->middleware('can:sh.role.view')->name('roles.index');
    Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('can:sh.role.view')->name('roles.show');
    Route::post('roles', [RoleController::class, 'store'])->middleware('can:sh.role.manage')->name('roles.store');
    Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('can:sh.role.manage')->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:sh.role.manage')->name('roles.destroy');

    Route::middleware('erp.super-admin')->group(function (): void {
        Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
        Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    });
});

Route::prefix('patients')->name('patients.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('/', [PatientController::class, 'index'])->middleware('can:sh.patient.view')->name('index');
    Route::post('/', [PatientController::class, 'store'])->middleware('can:sh.patient.create')->name('store');
    Route::get('lookup', [PatientController::class, 'lookup'])->middleware('can:sh.patient.view')->name('lookup');
    Route::get('{patient}', [PatientController::class, 'show'])->middleware('can:sh.patient.view')->name('show');
    Route::put('{patient}', [PatientController::class, 'update'])->middleware('can:sh.patient.update')->name('update');
});

/*
| Pickers for the billing form. Reference data with picker
| fields only, so any signed-in staff member may search it without a dedicated permission.
*/
Route::middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('doctors/lookup', [DoctorController::class, 'lookup'])->name('doctors.lookup');
    Route::get('staff/lookup', [StaffController::class, 'lookup'])->name('staff.lookup');
    Route::get('test-items/lookup', [TestItemController::class, 'lookup'])->name('test-items.lookup');
    Route::get('doctor-departments', DoctorDepartmentOptionController::class)->name('doctor-departments.index');
});

/*
| A referring doctor missing from the list is added on the spot (Doctor administrators and billing staff, see
| DoctorPolicy::create).
*/
Route::middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::post('doctors', [DoctorController::class, 'store'])->can('create', Doctor::class)->name('doctors.store');
});

Route::prefix('billing')->name('billing.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:sh.billing.view')->name('invoices.index');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware(['can:sh.billing.create', 'throttle:billing-create'])->name('invoices.store');
    Route::post('invoices/quote', [InvoiceController::class, 'quote'])->middleware(['can:sh.billing.create', 'throttle:billing-quote'])->name('invoices.quote');
    Route::post('invoices/collection-items', [InvoiceController::class, 'collectionItems'])->middleware(['can:sh.billing.create', 'throttle:billing-quote'])->name('invoices.collection-items');
    Route::get('health-package-invoices/packages', [HealthPackageInvoiceController::class, 'packages'])->middleware('can:sh.billing.create')->name('health-package-invoices.packages');
    Route::post('health-package-invoices', [HealthPackageInvoiceController::class, 'store'])->middleware(['can:sh.billing.create', 'throttle:billing-create'])->name('health-package-invoices.store');
    Route::get('corporate-checkup-invoices/companies', [CorporateCheckupInvoiceController::class, 'companies'])->middleware('can:sh.billing.create')->name('corporate-checkup-invoices.companies');
    Route::get('corporate-checkup-invoices/employees', [CorporateCheckupInvoiceController::class, 'employees'])->middleware('can:sh.billing.create')->name('corporate-checkup-invoices.employees');
    Route::get('corporate-checkup-invoices/employees/{employee}', [CorporateCheckupInvoiceController::class, 'employee'])->middleware('can:sh.billing.create')->name('corporate-checkup-invoices.employees.show');
    Route::post('corporate-checkup-invoices', [CorporateCheckupInvoiceController::class, 'store'])->middleware(['can:sh.billing.create', 'throttle:billing-create'])->name('corporate-checkup-invoices.store');
    Route::get('patient-types', [PatientTypeController::class, 'index'])->middleware('can:sh.billing.create')->name('patient-types.index');
    Route::get('discount-references/lookup', [DiscountReferenceController::class, 'lookup'])->middleware('can:sh.billing.create')->name('discount-references.lookup');
    Route::get('discount-approvals', [InvoiceDiscountController::class, 'index'])->can('viewDiscountApprovals', Billing::class)->name('discount-approvals.index');
    Route::get('refunds', [InvoiceRefundController::class, 'index'])->can('viewRefunds', Billing::class)->name('refunds.index');
    // The post-order forms scan or type an invoice no (the session branch's bills only).
    Route::get('invoices/find', [InvoiceController::class, 'find'])->middleware('can:sh.billing.view')->name('invoices.find');
    Route::get('invoices/{billing}', [InvoiceController::class, 'show'])->middleware('can:view,billing')->name('invoices.show');
    Route::patch('invoices/{billing}', [InvoiceUpdateController::class, 'update'])->middleware(['can:update,billing', 'throttle:billing-update'])->name('invoices.update');
    Route::put('invoices/{billing}/referral', [InvoiceReferralController::class, 'update'])->middleware(['can:changeReferral,billing', 'throttle:billing-update'])->name('invoices.referral.update');
    Route::get('invoices/{billing}/copies', [InvoiceController::class, 'copies'])->middleware('can:view,billing')->name('invoices.copies');
    Route::get('invoices/{billing}/preview', [InvoiceController::class, 'preview'])->middleware('can:view,billing')->name('invoices.preview');
    Route::get('invoices/{billing}/preview/customer-copy', [InvoiceController::class, 'previewCustomerCopy'])->middleware('can:viewCustomerCopy,billing')->name('invoices.preview.customer-copy');
    Route::get('invoices/{billing}/prescription', [InvoiceController::class, 'prescription'])->middleware('can:view,billing')->name('invoices.prescription');
    Route::post('invoices/{billing}/print', [InvoiceController::class, 'print'])->middleware('can:print,billing')->name('invoices.print');
    Route::post('invoices/{billing}/payments', [InvoiceDueController::class, 'store'])->middleware(['can:collectDue,billing', 'throttle:billing-due-collect'])->name('invoices.payments.store');
    Route::post('invoices/{billing}/refunds', [InvoiceRefundController::class, 'store'])->middleware(['can:refund,billing', 'throttle:billing-refund'])->name('invoices.refunds.store');
    Route::post('invoices/{billing}/payments/{payment}/print', [InvoiceDueController::class, 'print'])->scopeBindings()->middleware('can:printPayment,billing,payment')->name('invoices.payments.print');
    Route::post('invoices/{billing}/cancel', [InvoiceCancellationController::class, 'store'])->middleware(['can:cancel,billing', 'throttle:billing-cancel'])->name('invoices.cancel');
    Route::post('invoices/{billing}/items/quote', [InvoiceItemAdditionController::class, 'quote'])->middleware(['can:addItems,billing', 'throttle:billing-quote'])->name('invoices.items.quote');
    Route::post('invoices/{billing}/items/collection-items', [InvoiceItemAdditionController::class, 'collectionItems'])->middleware(['can:addItems,billing', 'throttle:billing-quote'])->name('invoices.items.collection-items');
    Route::post('invoices/{billing}/items', [InvoiceItemAdditionController::class, 'store'])->middleware(['can:addItems,billing', 'throttle:billing-item-add'])->name('invoices.items.store');
    Route::post('invoices/{billing}/changes/{change}/print', [InvoiceItemAdditionController::class, 'print'])->scopeBindings()->middleware('can:printChange,billing,change')->name('invoices.changes.print');
    Route::get('item-addition-approvals', [ItemAdditionApprovalController::class, 'index'])->middleware('can:sh.billing.item.add.approve')->name('item-addition-approvals.index');
    Route::post('invoices/{billing}/changes/{change}/approve', [ItemAdditionApprovalController::class, 'approve'])->scopeBindings()->middleware(['can:decideItemAddition,billing', 'throttle:billing-discount'])->name('invoices.changes.approve');
    Route::post('invoices/{billing}/changes/{change}/reject', [ItemAdditionApprovalController::class, 'reject'])->scopeBindings()->middleware(['can:decideItemAddition,billing', 'throttle:billing-discount'])->name('invoices.changes.reject');
    Route::post('invoices/{billing}/items/cancel', [InvoiceItemCancellationController::class, 'store'])->middleware(['can:cancelItems,billing', 'throttle:billing-item-cancel'])->name('invoices.items.cancel');
    Route::post('invoices/{billing}/discount/approve', [InvoiceDiscountController::class, 'approve'])->middleware(['can:decideDiscount,billing', 'throttle:billing-discount'])->name('invoices.discount.approve');
    Route::post('invoices/{billing}/discount/quote', [InvoiceDiscountChangeController::class, 'quote'])->middleware(['can:changeDiscount,billing', 'throttle:billing-quote'])->name('invoices.discount.quote');
    Route::put('invoices/{billing}/discount', [InvoiceDiscountChangeController::class, 'update'])->middleware(['can:changeDiscount,billing', 'throttle:billing-discount'])->name('invoices.discount.update');
    Route::post('invoices/{billing}/discount/reject', [InvoiceDiscountController::class, 'reject'])->middleware(['can:decideDiscount,billing', 'throttle:billing-discount'])->name('invoices.discount.reject');

    // Marketing > Discount Policies: the discount table; a policy is edited, never added or deleted (codes are seeded).
    Route::get('discount-policies', [DiscountPolicyController::class, 'index'])->middleware('can:sh.discount_policy.view')->name('discount-policies.index');
    Route::put('discount-policies/{discountPolicy}', [DiscountPolicyController::class, 'update'])->middleware(['can:sh.discount_policy.manage', 'throttle:discount-policy-write'])->name('discount-policies.update');

    // Marketing > Health Packages: set up for every branch; the form's live totals and Add Vacuette need the manage permission.
    Route::get('health-packages', [HealthPackageController::class, 'index'])->middleware('can:sh.health_package.view')->name('health-packages.index');
    Route::post('health-packages', [HealthPackageController::class, 'store'])->middleware(['can:sh.health_package.manage', 'throttle:health-package-write'])->name('health-packages.store');
    Route::post('health-packages/quote', [HealthPackageController::class, 'quote'])->middleware(['can:sh.health_package.manage', 'throttle:billing-quote'])->name('health-packages.quote');
    Route::post('health-packages/collection-items', [HealthPackageController::class, 'collectionItems'])->middleware(['can:sh.health_package.manage', 'throttle:billing-quote'])->name('health-packages.collection-items');
    Route::get('health-packages/{healthPackage}', [HealthPackageController::class, 'show'])->middleware('can:sh.health_package.view')->name('health-packages.show');
    Route::put('health-packages/{healthPackage}', [HealthPackageController::class, 'update'])->middleware(['can:sh.health_package.manage', 'throttle:health-package-write'])->name('health-packages.update');

    // Marketing > Corporate Checkups: corporates engaged for the pre-health checkup ({checkupCompany}: scope
    // pre_health_checkup or both), their exam groups and employees, for every branch. The group form's live totals
    // and Add Vacuette, and every write, need the manage permission.
    Route::get('corporate-checkups', [CorporateCheckupCompanyController::class, 'index'])->middleware('can:sh.corporate_checkup.view')->name('corporate-checkups.index');
    Route::post('corporate-checkups', [CorporateCheckupCompanyController::class, 'store'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('corporate-checkups.store');
    Route::post('corporate-checkups/groups/quote', [CorporateCheckupGroupController::class, 'quote'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:billing-quote'])->name('corporate-checkups.groups.quote');
    Route::post('corporate-checkups/groups/collection-items', [CorporateCheckupGroupController::class, 'collectionItems'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:billing-quote'])->name('corporate-checkups.groups.collection-items');
    Route::prefix('corporate-checkups/{checkupCompany}')->name('corporate-checkups.')->whereNumber('checkupCompany')->scopeBindings()->group(function (): void {
        Route::get('/', [CorporateCheckupCompanyController::class, 'show'])->middleware('can:sh.corporate_checkup.view')->name('show');
        Route::put('/', [CorporateCheckupCompanyController::class, 'update'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('update');

        Route::get('groups', [CorporateCheckupGroupController::class, 'index'])->middleware('can:sh.corporate_checkup.view')->name('groups.index');
        Route::post('groups', [CorporateCheckupGroupController::class, 'store'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('groups.store');
        Route::get('groups/{group}', [CorporateCheckupGroupController::class, 'show'])->middleware('can:sh.corporate_checkup.view')->name('groups.show');
        Route::put('groups/{group}', [CorporateCheckupGroupController::class, 'update'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('groups.update');

        Route::get('employees', [CorporateEmployeeController::class, 'index'])->middleware('can:sh.corporate_checkup.view')->name('employees.index');
        Route::post('employees', [CorporateEmployeeController::class, 'store'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('employees.store');
        Route::get('employees/template', [CorporateEmployeeController::class, 'template'])->middleware('can:sh.corporate_checkup.manage')->name('employees.template');
        Route::post('employees/import', [CorporateEmployeeController::class, 'import'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-employee-import'])->name('employees.import');
        Route::put('employees/{employee}', [CorporateEmployeeController::class, 'update'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('employees.update');
        Route::delete('employees/{employee}', [CorporateEmployeeController::class, 'destroy'])->middleware(['can:sh.corporate_checkup.manage', 'throttle:corporate-checkup-write'])->name('employees.destroy');
    });
});

/*
| Config > Marketing: the discount reference lists (`{discountReferenceList}` = corporates, labs, vendors,
| sister-concerns, director-shareholders, special-doctor-wards), bound in SharedServiceProvider.
*/
Route::prefix('marketing')->name('marketing.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('{discountReferenceList}', [DiscountReferenceListController::class, 'index'])->middleware('can:sh.discount_reference.view')->name('index');
    Route::post('{discountReferenceList}', [DiscountReferenceListController::class, 'store'])->middleware('can:sh.discount_reference.manage')->name('store');
    Route::get('{discountReferenceList}/{discountReference}', [DiscountReferenceListController::class, 'show'])->middleware('can:sh.discount_reference.view')->name('show');
    Route::put('{discountReferenceList}/{discountReference}', [DiscountReferenceListController::class, 'update'])->middleware('can:sh.discount_reference.manage')->name('update');
    Route::delete('{discountReferenceList}/{discountReference}', [DiscountReferenceListController::class, 'destroy'])->middleware('can:sh.discount_reference.manage')->name('destroy');
});

/*
| Diagnostic System > Configuration: the test catalog's test items (shown as "Exams") and their Additional Settings,
| consumables and urgent delivery items (test items too, under the test item permissions), the lab setup masters
| (sample types, report groups; under the test item permissions too) and departments. The forms' department options
| and the Vacuette & Needle tab's tube and needle search need only the test item view permission; their reserved codes,
| the create one.
*/
Route::prefix('catalog')->name('catalog.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('test-items', [TestItemCatalogController::class, 'index'])->middleware('can:sh.test_item.view')->name('test-items.index');
    Route::post('test-items', [TestItemCatalogController::class, 'store'])->middleware(['can:sh.test_item.create', 'throttle:catalog-write'])->name('test-items.store');
    Route::get('test-items/department-options', [TestItemCatalogController::class, 'departmentOptions'])->middleware('can:sh.test_item.view')->name('test-items.department-options');
    Route::get('test-items/service-item-options', [TestItemCatalogController::class, 'serviceItemOptions'])->middleware('can:sh.test_item.view')->name('test-items.service-item-options');
    Route::get('test-items/reserved-code-options', [TestItemCatalogController::class, 'reservedCodeOptions'])->middleware('can:sh.test_item.create')->name('test-items.reserved-code-options');
    Route::get('test-items/sample-type-options', [TestItemCatalogController::class, 'sampleTypeOptions'])->middleware('can:sh.test_item.view')->name('test-items.sample-type-options');
    Route::get('test-items/report-group-options', [TestItemCatalogController::class, 'reportGroupOptions'])->middleware('can:sh.test_item.view')->name('test-items.report-group-options');
    Route::get('test-items/{testItem}', [TestItemCatalogController::class, 'show'])->middleware('can:sh.test_item.view')->name('test-items.show');
    Route::put('test-items/{testItem}', [TestItemCatalogController::class, 'update'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('test-items.update');

    Route::get('test-items/{testItem}/settings', [ExamSettingsController::class, 'show'])->middleware('can:sh.test_item.view')->name('test-items.settings.show');
    Route::put('test-items/{testItem}/settings/sample-report', [ExamSettingsController::class, 'updateSampleReport'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('test-items.settings.sample-report');
    Route::put('test-items/{testItem}/settings/vacuette', [ExamSettingsController::class, 'updateVacuette'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('test-items.settings.vacuette');
    Route::put('test-items/{testItem}/settings/collections', [ExamSettingsController::class, 'updateCollections'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('test-items.settings.collections');

    Route::get('sample-types', [SampleTypeController::class, 'index'])->middleware('can:sh.test_item.view')->name('sample-types.index');
    Route::post('sample-types', [SampleTypeController::class, 'store'])->middleware(['can:sh.test_item.create', 'throttle:catalog-write'])->name('sample-types.store');
    Route::put('sample-types/{sampleType}', [SampleTypeController::class, 'update'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('sample-types.update');

    Route::get('report-groups', [ReportGroupController::class, 'index'])->middleware('can:sh.test_item.view')->name('report-groups.index');
    Route::post('report-groups', [ReportGroupController::class, 'store'])->middleware(['can:sh.test_item.create', 'throttle:catalog-write'])->name('report-groups.store');
    Route::put('report-groups/{reportGroup}', [ReportGroupController::class, 'update'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('report-groups.update');

    Route::get('consumables', [ConsumableController::class, 'index'])->middleware('can:sh.test_item.view')->name('consumables.index');
    Route::post('consumables', [ConsumableController::class, 'store'])->middleware(['can:sh.test_item.create', 'throttle:catalog-write'])->name('consumables.store');
    Route::get('consumables/reserved-code-options', [ConsumableController::class, 'reservedCodeOptions'])->middleware('can:sh.test_item.create')->name('consumables.reserved-code-options');
    Route::put('consumables/{consumable}', [ConsumableController::class, 'update'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('consumables.update');

    Route::get('urgent-delivery-items', [UrgentDeliveryItemController::class, 'index'])->middleware('can:sh.test_item.view')->name('urgent-delivery-items.index');
    Route::post('urgent-delivery-items', [UrgentDeliveryItemController::class, 'store'])->middleware(['can:sh.test_item.create', 'throttle:catalog-write'])->name('urgent-delivery-items.store');
    Route::put('urgent-delivery-items/{urgentDeliveryItem}', [UrgentDeliveryItemController::class, 'update'])->middleware(['can:sh.test_item.update', 'throttle:catalog-write'])->name('urgent-delivery-items.update');

    Route::get('departments', [DepartmentController::class, 'index'])->middleware('can:sh.department.view')->name('departments.index');
    Route::post('departments', [DepartmentController::class, 'store'])->middleware(['can:sh.department.create', 'throttle:catalog-write'])->name('departments.store');
    Route::put('departments/{department}', [DepartmentController::class, 'update'])->middleware(['can:sh.department.update', 'throttle:catalog-write'])->name('departments.update');
});

/*
| Miscellaneous > Barcode & Label: the GoDEX label designs that every module's label printing uses.
*/
Route::prefix('printing')->name('printing.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('barcode-labels', [BarcodeLabelController::class, 'index'])->middleware('can:sh.barcode_label.view')->name('barcode-labels.index');
    Route::post('barcode-labels', [BarcodeLabelController::class, 'store'])->middleware(['can:sh.barcode_label.manage', 'throttle:barcode-label-write'])->name('barcode-labels.store');
    Route::get('barcode-labels/{barcodeLabel}', [BarcodeLabelController::class, 'show'])->middleware('can:sh.barcode_label.view')->name('barcode-labels.show');
    Route::put('barcode-labels/{barcodeLabel}', [BarcodeLabelController::class, 'update'])->middleware(['can:sh.barcode_label.manage', 'throttle:barcode-label-write'])->name('barcode-labels.update');
    Route::delete('barcode-labels/{barcodeLabel}', [BarcodeLabelController::class, 'destroy'])->middleware(['can:sh.barcode_label.manage', 'throttle:barcode-label-write'])->name('barcode-labels.destroy');
});

Route::prefix('notifications')->name('notifications.')->middleware(['erp.auth', 'erp.password-changed'])->group(function (): void {
    Route::get('sms-logs', [SmsLogController::class, 'index'])->middleware('can:sh.sms_log.view')->name('sms-logs.index');
});
