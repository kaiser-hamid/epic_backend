<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Database\Factories\DepartmentFactory;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    $this->serviceCharges = DepartmentFactory::new()->charge()->create(['code' => Department::SERVICE_CHARGES, 'name' => 'Service Charges']);
});

/**
 * Sends a request to Diagnostic System > Configuration > Urgent Delivery as the catalog admin, granted the test item
 * view, create and update permissions unless the test grants otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function urgentDeliveryCatalog(mixed $test, string $method, string $path = '', array $payload = []): TestResponse
{
    if (! $test->catalogAdmin->branchPermissions()->exists()) {
        grantInBranch($test->catalogAdmin, $test->branch, SharedPermission::TestItemView, SharedPermission::TestItemCreate, SharedPermission::TestItemUpdate);
    }

    return signInToBranch($test, $test->catalogAdmin, $test->branch)->json($method, '/api/catalog/urgent-delivery-items'.$path, $payload);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function urgentDeliveryPayload(array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'name' => 'Urgent Delivery (1 Test)',
        'rate' => 5000,
        'urgent_min_lines' => 1,
        'urgent_max_lines' => 1,
        'is_active' => true,
        ...$overrides,
    ];
}

it('codes the item DC + its rate in taka, refusing a taken code, a part-taka rate and a maximum below the minimum', function () {
    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload())
        ->assertCreated()
        ->assertJsonPath('data.code', 'DC050')
        ->assertJsonPath('data.rate', 5000);

    expect(TestItem::where('code', 'DC050')->sole())
        ->kind->toBe(TestItemKind::UrgentDelivery)
        ->department_id->toBe($this->serviceCharges->id)
        ->discount_not_allowed->toBeTrue()
        ->discount_rate_bp->toBe(0)
        ->and(AuditLog::where('action', AuditAction::TestItemCreated)->count())->toBe(1);

    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload(['urgent_min_lines' => 2, 'urgent_max_lines' => 2]))
        ->assertJsonValidationErrors(['rate' => 'DC050 is already taken by another item with this rate. Edit or reactivate that one instead.']);
    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload(['rate' => 5050]))
        ->assertJsonValidationErrors(['rate']);
    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload(['rate' => 20000, 'urgent_min_lines' => 3, 'urgent_max_lines' => 2]))
        ->assertJsonValidationErrors(['urgent_max_lines' => 'The maximum cannot be less than the minimum.']);
    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload(['rate' => 15000, 'urgent_min_lines' => 3, 'urgent_max_lines' => null]))
        ->assertCreated()
        ->assertJsonPath('data.code', 'DC150')
        ->assertJsonPath('data.urgent_max_lines', null);
});

it('edits the name, urgent lines and status but never the rate its code comes from', function () {
    $item = TestItem::factory()->urgentDelivery(1, 1)->create(['code' => 'DC050', 'rate' => 5000, 'name' => 'Urgent (1)']);
    $edit = fn (array $overrides) => urgentDeliveryCatalog($this, 'PUT', "/{$item->id}", urgentDeliveryPayload(['idempotency_key' => null, ...$overrides]));

    $edit(['rate' => 6000])->assertJsonValidationErrors(['rate']);

    $edit(['name' => 'Urgent Delivery (1 Test)', 'urgent_max_lines' => 2, 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.code', 'DC050')
        ->assertJsonPath('data.urgent_max_lines', 2)
        ->assertJsonPath('data.is_active', false);

    expect(AuditLog::where('action', AuditAction::TestItemUpdated)->sole()->new_values)
        ->toBe(['name' => 'Urgent Delivery (1 Test)', 'urgent_max_lines' => 2, 'is_active' => false]);
});

it('keeps urgent delivery items on their own screen, apart from the Exams', function () {
    $urgent = TestItem::factory()->urgentDelivery(1, 1)->create(['code' => 'DC050', 'rate' => 5000]);
    $exam = TestItem::factory()->create(['code' => 'HM001']);
    signInToBranch($this, $this->catalogAdmin, $this->branch);

    expect(urgentDeliveryCatalog($this, 'GET')->assertOk()->json('data.*.code'))->toBe(['DC050'])
        ->and($this->getJson('/api/catalog/test-items')->assertOk()->json('data.*.code'))->toContain('HM001')->not->toContain('DC050');

    urgentDeliveryCatalog($this, 'PUT', "/{$exam->id}", urgentDeliveryPayload())->assertNotFound();
    $this->putJson("/api/catalog/test-items/{$urgent->id}", [
        'code' => 'DC050', 'name' => 'Urgent', 'kind' => 'urgent_delivery', 'department_id' => $urgent->department_id, 'rate' => 5000, 'is_active' => true,
    ])->assertJsonValidationErrors(['kind']);
});

it('refuses a new item while the Service Charges department is inactive', function () {
    $this->serviceCharges->update(['is_active' => false]);

    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload())
        ->assertConflict()
        ->assertJson(['code' => 'SERVICE_CHARGES_DEPARTMENT_MISSING']);

    expect(TestItem::where('kind', TestItemKind::UrgentDelivery)->exists())->toBeFalse();
});

it('needs the test item permission of each action', function () {
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::TestItemView);
    $item = TestItem::factory()->urgentDelivery(1, 1)->create(['code' => 'DC050', 'rate' => 5000]);

    urgentDeliveryCatalog($this, 'GET')->assertOk();
    urgentDeliveryCatalog($this, 'POST', payload: urgentDeliveryPayload())->assertForbidden();
    urgentDeliveryCatalog($this, 'PUT', "/{$item->id}", urgentDeliveryPayload())->assertForbidden();
});
