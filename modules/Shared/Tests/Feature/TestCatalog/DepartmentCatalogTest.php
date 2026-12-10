<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Database\Factories\DepartmentFactory;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
});

/**
 * Sends a request to Diagnostic System > Configuration > Departments as the catalog admin, granted view, create and
 * update unless the test grants otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function departmentCatalog(mixed $test, string $method, string $path = '', array $payload = []): TestResponse
{
    if (! $test->catalogAdmin->branchPermissions()->exists()) {
        grantInBranch($test->catalogAdmin, $test->branch, SharedPermission::DepartmentView, SharedPermission::DepartmentCreate, SharedPermission::DepartmentUpdate);
    }

    return signInToBranch($test, $test->catalogAdmin, $test->branch)->json($method, '/api/catalog/departments'.$path, $payload);
}

it('adds a department and audits it, refusing a code or numbering code already taken', function () {
    DepartmentFactory::new()->create(['code' => 'SERO', 'numbering_code' => 'SR'])->delete();
    $payload = ['code' => 'HAEM', 'numbering_code' => 'hm', 'name' => 'Haematology', 'test_type' => 'lab', 'kind' => 'process', 'is_active' => true];

    departmentCatalog($this, 'POST', payload: $payload)
        ->assertCreated()
        ->assertJsonPath('data.code', 'HAEM')
        ->assertJsonPath('data.numbering_code', 'HM')
        ->assertJsonPath('data.test_type', 'lab')
        ->assertJsonPath('data.test_items_count', 0);
    departmentCatalog($this, 'POST', payload: [...$payload, 'code' => 'sero', 'numbering_code' => 'SR'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => 'This code is already taken.', 'numbering_code' => 'This numbering code is already taken.']);
    departmentCatalog($this, 'POST', payload: [...$payload, 'code' => 'DCHG', 'numbering_code' => 'dc'])
        ->assertJsonValidationErrors(['numbering_code' => 'This numbering code is kept for urgent delivery items or consumables.']);

    expect(AuditLog::where('action', AuditAction::DepartmentCreated)->sole()->new_values)->toMatchArray(['code' => 'HAEM', 'numbering_code' => 'HM', 'name' => 'Haematology']);
});

it('copies a new name to its test items and fixes the codes, test type and kind once it has items', function () {
    $department = DepartmentFactory::new()->create(['code' => 'HAEM', 'numbering_code' => 'HM', 'name' => 'Haematology']);
    $item = TestItem::factory()->create(['department_id' => $department->id]);
    $payload = ['code' => 'HAEM', 'numbering_code' => 'HM', 'name' => 'Haematology & Coagulation', 'test_type' => 'lab', 'kind' => 'process', 'is_active' => false];

    departmentCatalog($this, 'PUT', "/{$department->id}", [...$payload, 'code' => 'HEM', 'numbering_code' => 'HE', 'test_type' => 'imaging', 'kind' => 'charge'])
        ->assertJsonValidationErrors([
            'code' => 'The code cannot change.',
            'numbering_code' => 'The numbering code cannot change.',
            'test_type' => 'The department has test items, so its test type cannot change.',
            'kind' => 'The department has test items, so its kind cannot change.',
        ]);

    departmentCatalog($this, 'PUT', "/{$department->id}", $payload)->assertOk()->assertJsonPath('data.test_items_count', 1);

    expect($item->refresh()->department_name)->toBe('Haematology & Coagulation')
        ->and(AuditLog::where('action', AuditAction::DepartmentUpdated)->sole()->new_values)
        ->toBe(['name' => 'Haematology & Coagulation', 'is_active' => false]);
});

it('changes the test type and kind of a department without items', function () {
    $department = DepartmentFactory::new()->create(['code' => 'DENT', 'numbering_code' => 'DN']);

    departmentCatalog($this, 'PUT', "/{$department->id}", ['code' => 'DENT', 'numbering_code' => 'DN', 'name' => 'Dental', 'test_type' => 'dental', 'kind' => 'charge', 'is_active' => true])
        ->assertOk()
        ->assertJsonPath('data.test_type', 'dental')
        ->assertJsonPath('data.kind', 'charge');
});

it('lists departments with their item count, filtered by search, test type and status', function () {
    $haematology = DepartmentFactory::new()->create(['code' => 'HAEM', 'name' => 'Haematology']);
    DepartmentFactory::new()->imaging()->create(['code' => 'XRAY', 'name' => 'X-Ray']);
    DepartmentFactory::new()->create(['code' => 'HIST', 'name' => 'Histopathology', 'is_active' => false]);
    TestItem::factory()->count(2)->create(['department_id' => $haematology->id]);
    $codes = fn (string $query) => departmentCatalog($this, 'GET', "?{$query}")->assertOk()->json('data.*.code');

    expect($codes('filter[search]=ology&sort=code'))->toBe(['HAEM', 'HIST'])
        ->and($codes('filter[test_type]=imaging'))->toBe(['XRAY'])
        ->and($codes('filter[is_active]=false'))->toBe(['HIST'])
        ->and(departmentCatalog($this, 'GET', '?filter[search]=HAEM')->json('data.0.test_items_count'))->toBe(2);
});

it('needs the permission of each action', function () {
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::DepartmentView);
    $department = Department::factory()->create();
    $payload = ['code' => $department->code, 'numbering_code' => $department->numbering_code, 'name' => 'Renamed', 'test_type' => 'lab', 'kind' => 'process', 'is_active' => true];

    departmentCatalog($this, 'GET')->assertOk();
    departmentCatalog($this, 'POST', payload: [...$payload, 'code' => 'NEW'])->assertForbidden();
    departmentCatalog($this, 'PUT', "/{$department->id}", $payload)->assertForbidden();
});
