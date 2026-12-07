<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Database\Factories\DepartmentFactory;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    $this->department = DepartmentFactory::new()->create(['code' => 'HAEM', 'name' => 'Haematology']);
});

/**
 * Sends a request to Diagnostic System > Configuration > Exams as the catalog admin, granted view, create and update
 * unless the test grants otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function testItemCatalog(mixed $test, string $method, string $path = '', array $payload = []): TestResponse
{
    if (! $test->catalogAdmin->branchPermissions()->exists()) {
        grantInBranch($test->catalogAdmin, $test->branch, SharedPermission::TestItemView, SharedPermission::TestItemCreate, SharedPermission::TestItemUpdate);
    }

    return signInToBranch($test, $test->catalogAdmin, $test->branch)->json($method, '/api/catalog/test-items'.$path, $payload);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function examPayload(mixed $test, array $overrides = []): array
{
    return [
        'code' => 'HAEM-001',
        'name' => 'Complete Blood Count',
        'kind' => 'exam',
        'department_id' => $test->department->id,
        'rate' => 50000,
        'is_active' => true,
        ...$overrides,
    ];
}

it('adds an exam with its collection settings under the department and audits it', function () {
    $edta = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT02', 'name' => 'EDTA Tube']);

    testItemCatalog($this, 'POST', payload: examPayload($this, [
        'short_name' => 'CBC', 'old_rate' => 45000, 'vat_rate_bp' => 500, 'discount_group' => 'pathology_regular',
        'discount_rate_bp' => 1000, 'normal_delivery_hours' => 6, 'urgent_delivery_hours' => 2, 'gender' => 'female',
        'container_item_id' => $edta->id, 'collect_individually' => true, 'needle' => 'separate', 'collection_count' => 2,
    ]))
        ->assertCreated()
        ->assertJsonPath('data.code', 'HAEM-001')
        ->assertJsonPath('data.department.name', 'Haematology')
        ->assertJsonPath('data.department_name', 'Haematology')
        ->assertJsonPath('data.test_type', 'lab')
        ->assertJsonPath('data.opens_record', true)
        ->assertJsonPath('data.rate', 50000)
        ->assertJsonPath('data.discount_rate_bp', 1000)
        ->assertJsonPath('data.container', ['id' => $edta->id, 'code' => 'CNT02', 'name' => 'EDTA Tube'])
        ->assertJsonPath('data.needle', 'separate')
        ->assertJsonPath('data.collection_count', 2);

    $item = TestItem::where('code', 'HAEM-001')->sole();
    expect($item->department_name)->toBe('Haematology')
        ->and($item->needle)->toBe(NeedleRequirement::Separate)
        ->and(AuditLog::where('action', AuditAction::TestItemCreated)->sole()->new_values)
        ->toMatchArray(['code' => 'HAEM-001', 'rate' => 50000, 'container_item_id' => $edta->id]);
});

it('refuses settings that do not belong to the item\'s kind', function () {
    testItemCatalog($this, 'POST', payload: examPayload($this, [
        'kind' => 'service', 'normal_delivery_hours' => 6, 'needle' => 'shared', 'urgent_min_lines' => 1, 'consumable_role' => 'needle',
    ]))->assertUnprocessable()->assertJson(['code' => 'VALIDATION_FAILED'])->assertJsonValidationErrors([
        'normal_delivery_hours' => 'Only exams have this setting.',
        'needle' => 'Only exams have this setting.',
        'urgent_min_lines' => 'Only urgent delivery items allow urgent lines.',
        'consumable_role' => 'Only consumables have a role.',
    ]);

    testItemCatalog($this, 'POST', payload: examPayload($this, ['kind' => 'urgent_delivery']))
        ->assertJsonValidationErrors(['urgent_min_lines']);
    testItemCatalog($this, 'POST', payload: examPayload($this, ['kind' => 'urgent_delivery', 'urgent_min_lines' => 3, 'urgent_max_lines' => 2]))
        ->assertJsonValidationErrors(['urgent_max_lines' => 'The maximum cannot be less than the minimum.']);
    testItemCatalog($this, 'POST', payload: examPayload($this, ['kind' => 'consumable']))
        ->assertJsonValidationErrors(['consumable_role' => 'A consumable needs its role.']);

    expect(TestItem::where('code', 'HAEM-001')->exists())->toBeFalse();
});

it('takes only an active container as an exam\'s tube', function () {
    $needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create();
    $oldTube = TestItem::factory()->consumable(ConsumableRole::Container)->create(['is_active' => false]);

    foreach ([$needle, $oldTube] as $notAContainer) {
        testItemCatalog($this, 'POST', payload: examPayload($this, ['container_item_id' => $notAContainer->id]))
            ->assertJsonValidationErrors(['container_item_id' => 'Pick an active container.']);
    }
});

it('keeps one active item per needle role', function () {
    $needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create();
    $payload = examPayload($this, ['code' => 'NDL03', 'kind' => 'consumable', 'consumable_role' => 'needle']);

    testItemCatalog($this, 'POST', payload: $payload)
        ->assertJsonValidationErrors(['consumable_role' => 'Another active item is already the Needle. Deactivate it first.']);
    testItemCatalog($this, 'POST', payload: [...$payload, 'is_active' => false])->assertCreated();

    $needle->update(['is_active' => false]);
    testItemCatalog($this, 'PUT', '/'.TestItem::where('code', 'NDL03')->sole()->id, $payload)->assertOk();
});

it('refuses a taken code, deleted items and other cases included, and an inactive department', function () {
    TestItem::factory()->create(['code' => 'HAEM-001'])->delete();
    $closed = DepartmentFactory::new()->create(['is_active' => false]);

    testItemCatalog($this, 'POST', payload: examPayload($this, ['code' => 'haem-001', 'department_id' => $closed->id]))
        ->assertJsonValidationErrors(['code' => 'This code is already taken.', 'department_id' => 'Pick an active department.']);
});

it('edits an item, keeping its code and kind and auditing only what changed', function () {
    $item = TestItem::factory()->create(['code' => 'HAEM-001', 'department_id' => $this->department->id, 'rate' => 50000, 'discount_group' => null]);
    $biochemistry = DepartmentFactory::new()->create(['name' => 'Biochemistry']);

    testItemCatalog($this, 'PUT', "/{$item->id}", examPayload($this, ['code' => 'HAEM-999', 'kind' => 'service']))
        ->assertJsonValidationErrors(['code' => 'The code cannot change.', 'kind' => 'The kind cannot change.']);

    testItemCatalog($this, 'PUT', "/{$item->id}", examPayload($this, [
        'name' => $item->name, 'department_id' => $biochemistry->id, 'rate' => 60000, 'is_active' => false,
    ]))->assertOk()->assertJsonPath('data.department_name', 'Biochemistry')->assertJsonPath('data.is_active', false);

    $audit = AuditLog::where('action', AuditAction::TestItemUpdated)->sole();
    expect($audit->old_values)->toBe(['department_id' => $this->department->id, 'department_name' => 'Haematology', 'rate' => 50000, 'is_active' => true])
        ->and($audit->new_values)->toBe(['department_id' => $biochemistry->id, 'department_name' => 'Biochemistry', 'rate' => 60000, 'is_active' => false]);
});

it('lists the catalog filtered by search, test type, kind and status', function () {
    TestItem::factory()->create(['code' => 'HAEM-001', 'name' => 'Blood Grouping', 'department_id' => $this->department->id]);
    TestItem::factory()->create(['code' => 'HAEM-002', 'name' => 'Bleeding Time', 'department_id' => $this->department->id, 'is_active' => false]);
    TestItem::factory()->create(['code' => 'USG-001', 'name' => 'Doppler Blood Flow', 'department_id' => DepartmentFactory::new()->imaging()]);
    TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT01', 'name' => 'Blood Tube']);
    $codes = fn (string $query) => testItemCatalog($this, 'GET', "?{$query}")->assertOk()->json('data.*.code');

    expect($codes('filter[search]=blood&sort=code'))->toBe(['CNT01', 'HAEM-001', 'USG-001'])
        ->and($codes('filter[test_type]=imaging'))->toBe(['USG-001'])
        ->and($codes('filter[kind]=consumable'))->toBe(['CNT01'])
        ->and($codes('filter[is_active]=false'))->toBe(['HAEM-002'])
        ->and($codes("filter[department_id]={$this->department->id}&sort=-code"))->toBe(['HAEM-002', 'HAEM-001']);
});

it('offers active departments and containers to the form', function () {
    DepartmentFactory::new()->create(['is_active' => false]);
    $tube = TestItem::factory()->consumable(ConsumableRole::Container)->create();
    TestItem::factory()->consumable(ConsumableRole::Container)->create(['is_active' => false]);
    TestItem::factory()->consumable(ConsumableRole::Needle)->create();

    testItemCatalog($this, 'GET', '/container-options')->assertOk()->assertJsonPath('data', [['id' => $tube->id, 'code' => $tube->code, 'name' => $tube->name]]);
    expect(testItemCatalog($this, 'GET', '/department-options')->json('data.*.id'))
        ->toEqualCanonicalizing(Department::where('is_active', true)->pluck('id')->all());
});

it('needs the permission of each action', function () {
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::TestItemView);
    $item = TestItem::factory()->create();

    testItemCatalog($this, 'GET')->assertOk();
    testItemCatalog($this, 'POST', payload: examPayload($this))->assertForbidden()->assertJson(['code' => 'FORBIDDEN']);
    testItemCatalog($this, 'PUT', "/{$item->id}", examPayload($this))->assertForbidden();

    $outsider = User::factory()->create();
    signInToBranch($this, $outsider, $this->branch)->getJson('/api/catalog/test-items')->assertForbidden();
});
