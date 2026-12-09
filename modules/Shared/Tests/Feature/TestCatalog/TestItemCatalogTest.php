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
use Modules\Shared\TestCatalog\Models\ReservedExamNumber;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    $this->department = DepartmentFactory::new()->create(['code' => 'HAEM', 'numbering_code' => 'HM', 'name' => 'Haematology']);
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
        'idempotency_key' => (string) Str::uuid(),
        'name' => 'Complete Blood Count',
        'kind' => 'exam',
        'department_id' => $test->department->id,
        'rate' => 50000,
        'is_active' => true,
        ...$overrides,
    ];
}

it('adds an exam with a generated code and its collection settings under the department, and audits it', function () {
    $edta = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT02', 'name' => 'EDTA Tube']);

    testItemCatalog($this, 'POST', payload: examPayload($this, [
        'short_name' => 'CBC', 'old_rate' => 45000, 'discount_group' => 'pathology_regular',
        'discount_rate_bp' => 1000, 'normal_delivery_hours' => 6, 'urgent_delivery_hours' => 2, 'gender' => 'female',
        'container_item_id' => $edta->id, 'collect_individually' => true, 'needle' => 'separate', 'collection_count' => 2,
    ]))
        ->assertCreated()
        ->assertJsonPath('data.code', 'HM001')
        ->assertJsonPath('data.department.name', 'Haematology')
        ->assertJsonPath('data.department_name', 'Haematology')
        ->assertJsonPath('data.test_type', 'lab')
        ->assertJsonPath('data.opens_record', true)
        ->assertJsonPath('data.rate', 50000)
        ->assertJsonPath('data.discount_rate_bp', 1000)
        ->assertJsonPath('data.container', ['id' => $edta->id, 'code' => 'CNT02', 'name' => 'EDTA Tube'])
        ->assertJsonPath('data.needle', 'separate')
        ->assertJsonPath('data.collection_count', 2);

    $item = TestItem::where('code', 'HM001')->sole();
    expect($item->department_name)->toBe('Haematology')
        ->and($item->needle)->toBe(NeedleRequirement::Separate)
        ->and(AuditLog::where('action', AuditAction::TestItemCreated)->sole()->new_values)
        ->toMatchArray(['code' => 'HM001', 'rate' => 50000, 'container_item_id' => $edta->id]);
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

    expect($this->department->testItems()->exists())->toBeFalse();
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
    $payload = examPayload($this, ['kind' => 'consumable', 'consumable_role' => 'needle']);

    testItemCatalog($this, 'POST', payload: $payload)
        ->assertJsonValidationErrors(['consumable_role' => 'Another active item is already the Needle. Deactivate it first.']);
    $spare = testItemCatalog($this, 'POST', payload: [...$payload, 'idempotency_key' => (string) Str::uuid(), 'is_active' => false])->assertCreated()->json('data');

    $needle->update(['is_active' => false]);
    testItemCatalog($this, 'PUT', "/{$spare['id']}", [...$payload, 'code' => $spare['code']])->assertOk();
});

it('generates the department\'s next code, skipping reserved numbers and codes already taken', function () {
    ReservedExamNumber::create(['number' => '002']);
    TestItem::factory()->create(['code' => 'HM003'])->delete();
    $code = fn () => testItemCatalog($this, 'POST', payload: examPayload($this))->assertCreated()->json('data.code');

    expect([$code(), $code()])->toBe(['HM001', 'HM004']);
});

it('takes a free reserved code of the department only', function () {
    ReservedExamNumber::create(['number' => '100']);
    $biochemistry = DepartmentFactory::new()->create(['numbering_code' => 'BC']);
    $closed = DepartmentFactory::new()->create(['is_active' => false]);

    testItemCatalog($this, 'POST', payload: examPayload($this, ['code' => 'hm100']))->assertCreated()->assertJsonPath('data.code', 'HM100');

    foreach (['HM100', 'HM005', 'BC100'] as $notFree) {
        testItemCatalog($this, 'POST', payload: examPayload($this, ['code' => $notFree]))
            ->assertJsonValidationErrors(['code' => 'Pick a free reserved code of this department.']);
    }

    testItemCatalog($this, 'POST', payload: examPayload($this, ['code' => 'BC100', 'department_id' => $biochemistry->id]))->assertCreated();
    testItemCatalog($this, 'POST', payload: examPayload($this, ['department_id' => $closed->id]))
        ->assertJsonValidationErrors(['department_id' => 'Pick an active department.']);
});

it('offers the department\'s free reserved codes, narrowed by search', function () {
    foreach (['100', '111', '220'] as $number) {
        ReservedExamNumber::create(['number' => $number]);
    }
    TestItem::factory()->create(['code' => 'HM100']);
    $codes = fn (string $query) => testItemCatalog($this, 'GET', "/reserved-code-options?department_id={$this->department->id}{$query}")
        ->assertOk()->json('data.*.code');

    expect($codes(''))->toBe(['HM111', 'HM220'])
        ->and($codes('&search=m2'))->toBe(['HM220']);
});

it('returns the item already saved when the same form is submitted again', function () {
    $payload = examPayload($this);

    $first = testItemCatalog($this, 'POST', payload: $payload)->assertCreated()->json('data.id');
    $again = testItemCatalog($this, 'POST', payload: $payload)->assertSuccessful()->json('data.id');

    expect($again)->toBe($first)->and($this->department->testItems()->count())->toBe(1);
});

it('edits an item, keeping its code, kind and department and auditing only what changed', function () {
    $item = TestItem::factory()->create(['code' => 'HM001', 'department_id' => $this->department->id, 'rate' => 50000, 'discount_group' => null]);
    $biochemistry = DepartmentFactory::new()->create(['name' => 'Biochemistry']);

    testItemCatalog($this, 'PUT', "/{$item->id}", examPayload($this, ['code' => 'HM999', 'kind' => 'service', 'department_id' => $biochemistry->id]))
        ->assertJsonValidationErrors([
            'code' => 'The code cannot change.',
            'kind' => 'The kind cannot change.',
            'department_id' => 'The department cannot change.',
        ]);

    testItemCatalog($this, 'PUT', "/{$item->id}", examPayload($this, [
        'code' => 'HM001', 'name' => $item->name, 'rate' => 60000, 'is_active' => false,
    ]))->assertOk()->assertJsonPath('data.code', 'HM001')->assertJsonPath('data.is_active', false);

    $audit = AuditLog::where('action', AuditAction::TestItemUpdated)->sole();
    expect($audit->old_values)->toBe(['rate' => 50000, 'is_active' => true])
        ->and($audit->new_values)->toBe(['rate' => 60000, 'is_active' => false]);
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

it('keeps Discount Not Allowed and an own discount of 0 % in step', function (array $discount, bool $notAllowed, ?int $rateBp) {
    testItemCatalog($this, 'POST', payload: examPayload($this, $discount))
        ->assertCreated()
        ->assertJsonPath('data.discount_not_allowed', $notAllowed)
        ->assertJsonPath('data.discount_rate_bp', $rateBp);
})->with([
    'ticked with an own discount typed' => [['discount_not_allowed' => true, 'discount_rate_bp' => 1200], true, 0],
    'own discount 0, not ticked' => [['discount_not_allowed' => false, 'discount_rate_bp' => 0], true, 0],
    'own discount 12 %, not ticked' => [['discount_not_allowed' => false, 'discount_rate_bp' => 1200], false, 1200],
]);
