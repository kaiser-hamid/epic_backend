<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Database\Factories\DepartmentFactory;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\ReservedExamNumber;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    $this->serviceCharges = DepartmentFactory::new()->charge()->create(['code' => Department::SERVICE_CHARGES, 'name' => 'Service Charges']);
});

/**
 * Sends a request to Diagnostic System > Configuration > Consumables as the catalog admin, granted the test item view,
 * create and update permissions unless the test grants otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function consumableCatalog(mixed $test, string $method, string $path = '', array $payload = []): TestResponse
{
    if (! $test->catalogAdmin->branchPermissions()->exists()) {
        grantInBranch($test->catalogAdmin, $test->branch, SharedPermission::TestItemView, SharedPermission::TestItemCreate, SharedPermission::TestItemUpdate);
    }

    return signInToBranch($test, $test->catalogAdmin, $test->branch)->json($method, '/api/catalog/consumables'.$path, $payload);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function consumablePayload(array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'name' => 'EDTA Tube (Purple)',
        'consumable_role' => 'container',
        'rate' => 3000,
        'is_active' => true,
        ...$overrides,
    ];
}

it('adds a consumable under Service Charges with its type\'s next code, never discounted, and audits it', function () {
    ReservedExamNumber::create(['number' => '002']);
    TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'C0003'])->delete();
    TestItem::factory()->consumable(ConsumableRole::Needle)->create(['code' => 'NDL001', 'is_active' => false]);
    $code = fn (array $overrides = []) => consumableCatalog($this, 'POST', payload: consumablePayload($overrides))->assertCreated()->json('data.code');
    $needle = ['consumable_role' => 'child_needle', 'name' => 'Butterfly Needle'];

    expect([$code(), $code(), $code(), $code($needle)])->toBe(['C0001', 'C0002', 'C0004', 'NDL003']);

    expect(TestItem::where('code', 'C0001')->sole())
        ->kind->toBe(TestItemKind::Consumable)
        ->consumable_role->toBe(ConsumableRole::Container)
        ->department_id->toBe($this->serviceCharges->id)
        ->discount_not_allowed->toBeTrue()
        ->discount_rate_bp->toBe(0)
        ->and(AuditLog::where('action', AuditAction::TestItemCreated)->count())->toBe(4);
});

it('takes and offers only the free reserved codes of a needle\'s type, and none for a container', function () {
    foreach (['100', '111'] as $number) {
        ReservedExamNumber::create(['number' => $number]);
    }
    $needle = fn (array $overrides) => consumablePayload(['consumable_role' => 'child_needle', 'name' => 'Butterfly Needle', 'is_active' => false, ...$overrides]);

    consumableCatalog($this, 'POST', payload: $needle(['code' => 'ndl100']))->assertCreated()->assertJsonPath('data.code', 'NDL100');

    foreach (['NDL100', 'NDL005', 'CNT111'] as $notFree) {
        consumableCatalog($this, 'POST', payload: $needle(['code' => $notFree]))
            ->assertJsonValidationErrors(['code' => 'Pick a free reserved code starting with NDL.']);
    }

    consumableCatalog($this, 'POST', payload: consumablePayload(['code' => 'C0100']))
        ->assertJsonValidationErrors(['code' => 'A container code is generated; leave it empty.']);

    $options = fn (string $query) => consumableCatalog($this, 'GET', "/reserved-code-options?{$query}")->assertOk()->json('data.*.code');
    expect($options('consumable_role=container'))->toBe([])
        ->and($options('consumable_role=needle'))->toBe(['NDL111'])
        ->and($options('consumable_role=needle&search=11'))->toBe(['NDL111']);
});

it('edits the name, rate and status but never the type its code comes from', function () {
    $tube = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT001', 'name' => 'EDTA', 'rate' => 3000]);
    $edit = fn (array $overrides) => consumableCatalog($this, 'PUT', "/{$tube->id}", consumablePayload(['idempotency_key' => null, ...$overrides]));

    $edit(['consumable_role' => 'needle'])->assertJsonValidationErrors(['consumable_role' => 'The type cannot change.']);

    $edit(['rate' => 3500, 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.code', 'CNT001')
        ->assertJsonPath('data.rate', 3500)
        ->assertJsonPath('data.is_active', false);

    expect(AuditLog::where('action', AuditAction::TestItemUpdated)->sole()->new_values)
        ->toBe(['name' => 'EDTA Tube (Purple)', 'rate' => 3500, 'is_active' => false]);
});

it('keeps one active item per needle role', function () {
    $needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create();
    $payload = consumablePayload(['consumable_role' => 'needle', 'name' => 'Vacuette Needle']);

    consumableCatalog($this, 'POST', payload: $payload)
        ->assertJsonValidationErrors(['consumable_role' => 'Another active item is already the Needle. Deactivate it first.']);
    $spare = consumableCatalog($this, 'POST', payload: [...$payload, 'is_active' => false])->assertCreated()->json('data');

    $needle->update(['is_active' => false]);
    consumableCatalog($this, 'PUT', "/{$spare['id']}", [...$payload, 'idempotency_key' => null])->assertOk();
});

it('keeps consumables on their own screen, apart from the Exams', function () {
    $tube = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT001', 'name' => 'EDTA']);
    TestItem::factory()->consumable(ConsumableRole::Needle)->create(['code' => 'NDL001', 'name' => 'Needle']);
    $exam = TestItem::factory()->create(['code' => 'HM001']);
    $codes = fn (string $query) => consumableCatalog($this, 'GET', "?{$query}")->assertOk()->json('data.*.code');

    expect($codes('sort=code'))->toBe(['CNT001', 'NDL001'])
        ->and($codes('filter[consumable_role]=needle'))->toBe(['NDL001'])
        ->and($this->getJson('/api/catalog/test-items')->assertOk()->json('data.*.code'))->toContain('HM001')->not->toContain('CNT001');

    consumableCatalog($this, 'PUT', "/{$exam->id}", consumablePayload())->assertNotFound();
    $this->putJson("/api/catalog/test-items/{$tube->id}", [
        'code' => 'CNT001', 'name' => 'EDTA', 'kind' => 'consumable', 'department_id' => $tube->department_id, 'rate' => 3000, 'is_active' => true,
    ])->assertJsonValidationErrors(['kind' => 'Consumables are managed under Configuration > Consumables.']);
});

it('needs the test item permission of each action', function () {
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::TestItemView);
    $tube = TestItem::factory()->consumable(ConsumableRole::Container)->create();

    consumableCatalog($this, 'GET')->assertOk();
    consumableCatalog($this, 'POST', payload: consumablePayload())->assertForbidden();
    consumableCatalog($this, 'GET', '/reserved-code-options?consumable_role=container')->assertForbidden();
    consumableCatalog($this, 'PUT', "/{$tube->id}", consumablePayload())->assertForbidden();
});
