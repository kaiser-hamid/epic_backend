<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->marketer = User::factory()->create();
    grantInBranch($this->marketer, $this->branch, SharedPermission::HealthPackageView, SharedPermission::HealthPackageManage);

    $this->needle = TestItem::factory()->consumable(ConsumableType::Needle)->create(['code' => 'NDL01', 'rate' => 2_000]);
    $this->edta = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT02', 'rate' => 3_000]);
    $haematology = Department::factory()->create();
    $this->cbc = TestItem::factory()->collection([$this->edta, $this->needle])->create(['department_id' => $haematology->id, 'rate' => 50_000]);
    $this->esr = TestItem::factory()->collection([$this->edta, $this->needle])->create(['department_id' => $haematology->id, 'rate' => 30_000]);
    $this->xray = TestItem::factory()->create(['rate' => 70_000]);
});

/**
 * Sends a request to Marketing > Health Packages as the marketer (view and manage).
 *
 * @param  array<string, mixed>  $payload
 */
function healthPackages(TestCase $test, string $method, string $path = '', array $payload = []): TestResponse
{
    return signInToBranch($test, $test->marketer, $test->branch)->json($method, '/api/billing/health-packages'.$path, $payload);
}

/**
 * A package of CBC, ESR and X-Ray with the needle and EDTA tube they need (exams 1,500 tk + vacuette 50 tk), sold at
 * 1,200 tk.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function healthPackagePayload(TestCase $test, array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'name' => 'Executive Checkup',
        'gender' => 'female',
        'items' => [
            ['test_item_id' => $test->cbc->id],
            ['test_item_id' => $test->esr->id],
            ['test_item_id' => $test->xray->id],
            ['test_item_id' => $test->needle->id],
            ['test_item_id' => $test->edta->id],
        ],
        'package_price' => 120_000,
        'delivery_hours' => 24,
        'is_active' => true,
        ...$overrides,
    ];
}

it('saves a package with its exams and vacuettes, the discount being what they cost today above its price, and audits it', function () {
    $response = healthPackages($this, 'POST', payload: healthPackagePayload($this))->assertCreated();

    expect($response->json('data.totals'))->toBe([
        'exam_amount' => 150_000,
        'consumable_amount' => 5_000,
        'total_amount' => 155_000,
        'package_price' => 120_000,
        'discount_amount' => 35_000,
        'is_priced_above_total' => false,
    ])
        ->and(array_column($response->json('data.items'), 'code'))->toBe([$this->cbc->code, $this->esr->code, $this->xray->code, 'NDL01', 'CNT02'])
        ->and($response->json('data.is_billable'))->toBeTrue()
        ->and($response->json('data.gender'))->toBe('female')
        ->and(AuditLog::where('action', AuditAction::HealthPackageCreated)->sole()->new_values['items'])->toHaveCount(5);
});

it('refuses a package whose needles and containers are not the ones its exams need', function () {
    $withoutTube = healthPackagePayload($this, ['items' => [
        ['test_item_id' => $this->cbc->id],
        ['test_item_id' => $this->needle->id],
    ]]);

    healthPackages($this, 'POST', payload: $withoutTube)->assertUnprocessable()->assertJsonPath('code', 'COLLECTION_ITEMS_MISMATCH');

    expect(HealthPackage::count())->toBe(0);
});

it('refuses a price above what the items cost today, a service, a repeated exam and a name already taken', function () {
    HealthPackage::factory()->create(['name' => 'Executive Checkup']);
    $service = TestItem::factory()->service()->create();

    healthPackages($this, 'POST', payload: healthPackagePayload($this, ['name' => 'Basic Checkup', 'package_price' => 155_100]))
        ->assertJsonValidationErrors(['package_price' => 'The price can be at most 1,550.00 tk, what its items cost today.']);

    healthPackages($this, 'POST', payload: healthPackagePayload($this, [
        'name' => 'executive checkup ',
        'items' => [['test_item_id' => $service->id], ['test_item_id' => $this->xray->id, 'quantity' => 2]],
    ]))->assertJsonValidationErrors([
        'name' => 'Another package already has this name.',
        'items.0.test_item_id' => "{$service->name} is not an exam; only exams can be added.",
        'items.1.quantity' => "{$this->xray->name} can be added once.",
    ]);
});

it('keeps the price when the catalog rates change, so only the discount moves, and lets a package priced above it be deactivated', function () {
    $package = HealthPackage::factory()->withItems([$this->xray])->create(['package_price' => 60_000]);

    $this->xray->update(['rate' => 80_000]);
    healthPackages($this, 'GET', "/{$package->id}")
        ->assertJsonPath('data.totals.package_price', 60_000)
        ->assertJsonPath('data.totals.discount_amount', 20_000)
        ->assertJsonPath('data.is_billable', true);

    $this->xray->update(['rate' => 50_000]);
    healthPackages($this, 'GET', "/{$package->id}")
        ->assertJsonPath('data.totals.discount_amount', 0)
        ->assertJsonPath('data.totals.is_priced_above_total', true)
        ->assertJsonPath('data.is_billable', false);

    $save = fn (bool $isActive) => healthPackages($this, 'PUT', "/{$package->id}", [
        'name' => $package->name,
        'gender' => 'both',
        'items' => [['test_item_id' => $this->xray->id]],
        'package_price' => 60_000,
        'delivery_hours' => 24,
        'is_active' => $isActive,
    ]);

    $save(true)->assertJsonValidationErrors('package_price');
    $save(false)->assertOk()->assertJsonPath('data.is_active', false);
});

it('edits a package\'s items and price, auditing the old and new items', function () {
    $package = HealthPackage::factory()->withItems([$this->xray])->create(['name' => 'Executive Checkup', 'package_price' => 60_000]);

    healthPackages($this, 'PUT', "/{$package->id}", healthPackagePayload($this, ['idempotency_key' => null]))
        ->assertOk()
        ->assertJsonPath('data.totals.package_price', 120_000)
        ->assertJsonCount(5, 'data.items');

    $audit = AuditLog::where('action', AuditAction::HealthPackageUpdated)->sole();

    expect($audit->old_values)->toMatchArray(['gender' => 'both', 'package_price' => 60_000, 'items' => [['test_item_id' => $this->xray->id, 'quantity' => 1]]])
        ->and($audit->new_values['items'])->toHaveCount(5);
});

it('lets only the manage permission add or edit a package', function () {
    $viewer = User::factory()->create();
    grantInBranch($viewer, $this->branch, SharedPermission::HealthPackageView);

    signInToBranch($this, $viewer, $this->branch)->getJson('/api/billing/health-packages')->assertOk();
    signInToBranch($this, $viewer, $this->branch)->postJson('/api/billing/health-packages', healthPackagePayload($this))->assertForbidden();
});
