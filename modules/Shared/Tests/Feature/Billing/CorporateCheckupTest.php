<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Services\DiscountReferenceDirectory;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->marketer = User::factory()->create();
    grantInBranch($this->marketer, $this->branch, SharedPermission::CorporateCheckupView, SharedPermission::CorporateCheckupManage);

    $this->needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create(['rate' => 2_000]);
    $this->edta = TestItem::factory()->consumable(ConsumableRole::Container)->create(['rate' => 3_000]);
    $this->cbc = TestItem::factory()->collection($this->edta)->create(['rate' => 50_000]);
    $this->xray = TestItem::factory()->create(['rate' => 70_000]);

    $this->company = Corporate::factory()->checkup()->create(['name' => 'X Corporation']);
    $this->groupA = CorporateCheckupGroup::factory()->withItems([$this->cbc, $this->xray, $this->needle, $this->edta])
        ->create(['corporate_id' => $this->company->id, 'name' => 'Group A', 'package_price' => 100_000]);
});

/**
 * Sends a request to Marketing > Corporate Checkups as the marketer (view and manage).
 *
 * @param  array<string, mixed>  $payload
 */
function corporateCheckups(TestCase $test, string $method, string $path = '', array $payload = []): TestResponse
{
    return signInToBranch($test, $test->marketer, $test->branch)->json($method, '/api/billing/corporate-checkups'.$path, $payload);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function employeePayload(TestCase $test, array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'employee_code' => 'E-1023',
        'name' => 'Rahim Uddin',
        'phone' => '01711000000',
        'gender' => 'male',
        'age_years' => 40,
        'designation' => 'Engineer',
        'corporate_checkup_group_id' => $test->groupA->id,
        'is_active' => true,
        ...$overrides,
    ];
}

/**
 * A sheet with the template's headings and the given rows, as an uploaded CSV.
 *
 * @param  list<list<string>>  $rows
 */
function employeeSheet(array $rows): UploadedFile
{
    $lines = ['Employee ID,Name,Phone,Gender,Age,Date of Birth,Designation,Exam Group,Blood Group,NID'];

    foreach ($rows as $row) {
        $lines[] = implode(',', $row);
    }

    return UploadedFile::fake()->createWithContent('employees.csv', implode("\n", $lines));
}

it('keeps a checkup-only corporate out of the Corporate Patient discount, and one with checkup records in checkup scope', function () {
    Corporate::factory()->create(['name' => 'X Discount Ltd.']);
    $directory = app(DiscountReferenceDirectory::class);

    expect(array_column($directory->search(DiscountReferenceType::Corporate, 'X'), 'name'))->toBe(['X Discount Ltd.']);

    grantInBranch($this->marketer, $this->branch, SharedPermission::DiscountReferenceView, SharedPermission::DiscountReferenceManage);
    signInToBranch($this, $this->marketer, $this->branch)->putJson("/api/marketing/corporates/{$this->company->id}", [
        'name' => 'X Corporation', 'scope' => 'discount', 'is_active' => true,
    ])->assertJsonValidationErrors(['scope' => 'This corporate has checkup groups or employees, so it must keep the pre-health checkup.']);

    signInToBranch($this, $this->marketer, $this->branch)->deleteJson("/api/marketing/corporates/{$this->company->id}")
        ->assertConflict()->assertJsonPath('code', 'DISCOUNT_REFERENCE_IN_USE');
});

it('lists only the corporates engaged for the checkup, with their counts', function () {
    Corporate::factory()->create(['name' => 'Discount Only Ltd.']);
    CorporateEmployee::factory()->create(['corporate_checkup_group_id' => $this->groupA->id]);

    corporateCheckups($this, 'GET')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'X Corporation')
        ->assertJsonPath('data.0.groups_count', 1)
        ->assertJsonPath('data.0.employees_count', 1)
        ->assertJsonPath('data.0.checked_up_count', 0);
});

it('adds an exam group composed like a health package, named uniquely within its company only', function () {
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'name' => 'group a',
        'items' => [['test_item_id' => $this->cbc->id], ['test_item_id' => $this->needle->id], ['test_item_id' => $this->edta->id]],
        'package_price' => 50_000,
        'delivery_hours' => 48,
        'is_active' => true,
    ];

    corporateCheckups($this, 'POST', "/{$this->company->id}/groups", $payload)
        ->assertJsonValidationErrors(['name' => 'Another exam group of this company has this name.']);

    corporateCheckups($this, 'POST', "/{$this->company->id}/groups", [...$payload, 'name' => 'Group B', 'items' => [['test_item_id' => $this->cbc->id]]])
        ->assertUnprocessable()->assertJsonPath('code', 'COLLECTION_ITEMS_MISMATCH');

    $other = Corporate::factory()->checkup()->create();
    corporateCheckups($this, 'POST', "/{$other->id}/groups", $payload)->assertCreated()
        ->assertJsonPath('data.totals.total_amount', 55_000)
        ->assertJsonPath('data.totals.discount_amount', 5_000);

    expect(AuditLog::where('action', AuditAction::CorporateCheckupGroupCreated)->count())->toBe(1);
});

it('adds an employee of the company with one of its groups, the employee ID unique within it', function () {
    $this->travelTo(now()->setDate(2026, 12, 17));

    corporateCheckups($this, 'POST', "/{$this->company->id}/employees", employeePayload($this))->assertCreated()
        ->assertJsonPath('data.group.name', 'Group A')
        ->assertJsonPath('data.date_of_birth', '1986-12-17')
        ->assertJsonPath('data.age_label', '40Y')
        ->assertJsonPath('data.checkup', null);

    corporateCheckups($this, 'POST', "/{$this->company->id}/employees", employeePayload($this, ['employee_code' => 'e-1023']))
        ->assertJsonValidationErrors(['employee_code' => 'Another employee of this company has this employee ID.']);

    $foreignGroup = CorporateCheckupGroup::factory()->create();
    corporateCheckups($this, 'POST', "/{$this->company->id}/employees", employeePayload($this, ['employee_code' => 'E-2', 'corporate_checkup_group_id' => $foreignGroup->id]))
        ->assertJsonValidationErrors(['corporate_checkup_group_id' => 'Choose one of this company\'s exam groups.']);

    corporateCheckups($this, 'POST', "/{$this->company->id}/employees", employeePayload($this, ['employee_code' => 'E-3', 'age_years' => null]))
        ->assertJsonValidationErrors(['age_years']);
});

it('locks an employee with a live checkup bill and frees them once it is cancelled', function () {
    $employee = CorporateEmployee::factory()->create(['corporate_checkup_group_id' => $this->groupA->id]);
    $bill = Billing::factory()->create(['corporate_employee_id' => $employee->id, 'branch_id' => $this->branch->id]);

    corporateCheckups($this, 'PUT', "/{$this->company->id}/employees/{$employee->id}", employeePayload($this))
        ->assertConflict()->assertJsonPath('code', 'CORPORATE_EMPLOYEE_LOCKED');
    corporateCheckups($this, 'DELETE', "/{$this->company->id}/employees/{$employee->id}")
        ->assertConflict()->assertJsonPath('code', 'CORPORATE_EMPLOYEE_LOCKED');

    $bill->update(['status' => BillingStatus::Cancelled]);

    corporateCheckups($this, 'PUT', "/{$this->company->id}/employees/{$employee->id}", employeePayload($this))->assertOk()
        ->assertJsonPath('data.name', 'Rahim Uddin')
        ->assertJsonPath('data.is_locked', false);
    expect(AuditLog::where('action', AuditAction::CorporateEmployeeUpdated)->count())->toBe(1);
});

it('imports a sheet all or nothing, reporting each row\'s problems', function () {
    CorporateEmployee::factory()->create(['corporate_checkup_group_id' => $this->groupA->id, 'employee_code' => 'E-9']);

    corporateCheckups($this, 'POST', "/{$this->company->id}/employees/import", ['file' => employeeSheet([
        ['E-1', 'Karim', '1711000001', 'M', '30', '', 'Clerk', 'group a', 'B+', ''],
        ['E-9', 'Salma', '01711000002', 'female', '', '1990-01-31', 'Manager', 'Group A', '', ''],
        ['E-1', 'Rafiq', '017', 'x', '', '', '', 'Group Z', '', ''],
    ])])->assertUnprocessable()->assertJsonValidationErrors([
        'rows.3.employee_code' => 'Row 3: Another employee of this company has this employee ID.',
        'rows.4.employee_code' => 'Row 4: Row 2 has the same employee ID.',
        'rows.4.phone',
        'rows.4.gender',
        'rows.4.age_years',
        'rows.4.designation',
        'rows.4.group' => 'Row 4: This company has no exam group named Group Z.',
    ])->assertJsonMissingValidationErrors(['rows.2.phone', 'rows.2.group']);

    expect(CorporateEmployee::count())->toBe(1);

    corporateCheckups($this, 'POST', "/{$this->company->id}/employees/import", ['file' => employeeSheet([
        ['E-1', 'Karim', '1711000001', 'M', '30', '', 'Clerk', 'group a', 'B+', ''],
        ['E-2', 'Salma', '01711000002', 'female', '', '1990-01-31', 'Manager', 'Group A', '', ''],
    ])])->assertOk()->assertJsonPath('data.imported', 2);

    expect(CorporateEmployee::where('employee_code', 'E-1')->sole())
        ->phone->toBe('01711000001')
        ->blood_group->value->toBe('B_POS')
        ->corporate_checkup_group_id->toBe($this->groupA->id)
        ->and(AuditLog::where('action', AuditAction::CorporateEmployeesImported)->count())->toBe(2);
});

it('refuses the checkup screens to a corporate engaged for the discount only', function () {
    $discountOnly = Corporate::factory()->create();

    corporateCheckups($this, 'GET', "/{$discountOnly->id}/employees")->assertNotFound();
});
