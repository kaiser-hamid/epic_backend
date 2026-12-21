<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);

    $this->needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create(['code' => 'NDL01', 'rate' => 2000]);
    $this->butterfly = TestItem::factory()->consumable(ConsumableRole::ChildNeedle)->create(['code' => 'NDL02', 'rate' => 5000]);
    $this->edta = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT02', 'rate' => 3000]);
    $this->redTube = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT01', 'rate' => 3000]);
    $this->haematology = Department::factory()->create();
    $this->biochemistry = Department::factory()->create();
});

/**
 * Add Vacuette: the needles and containers for the bill's lines.
 *
 * @param  array<string, mixed>  $payload
 */
function addVacuette(TestCase $test, array $payload): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/invoices/collection-items', $payload);
}

/**
 * @param  list<TestItem>  $items
 * @return list<array{test_item_id: int}>
 */
function billLines(array $items): array
{
    return array_map(fn (TestItem $item): array => ['test_item_id' => $item->id], $items);
}

/**
 * @return array<string, int> code => quantity
 */
function vacuette(TestResponse $response): array
{
    return collect($response->json('data'))->mapWithKeys(fn (array $line): array => [$line['code'] => $line['quantity']])->all();
}

/**
 * Saves a bill for a 5-month-old new patient.
 *
 * @param  list<array<string, int>>  $items
 */
function saveInfantBill(TestCase $test, array $items): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'paid_amount' => 0,
        'patient' => ['name' => 'Baby Rahim', 'age_years' => 0, 'age_months' => 5],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => now()->toIso8601String(),
        'items' => $items,
    ]);
}

it('gives one shared needle and one container per department and tube type', function () {
    $exam = fn (Department $department, ?TestItem $container, NeedleRequirement $needle = NeedleRequirement::Shared, bool $individually = false) => TestItem::factory()
        ->collection($container, $needle, $individually)
        ->create(['department_id' => $department->id]);
    $exams = [
        $exam($this->haematology, $this->edta),
        $exam($this->haematology, $this->edta),
        $exam($this->biochemistry, $this->edta),
        $exam($this->biochemistry, $this->redTube),
        $exam($this->biochemistry, $this->redTube, individually: true),
        $exam($this->haematology, null, NeedleRequirement::None),
    ];

    $response = addVacuette($this, ['items' => billLines([...$exams, $this->needle])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 1, 'CNT02' => 2, 'CNT01' => 2])
        ->and($response->json('data.0.kind'))->toBe('consumable');
});

it('takes a needle per collection time and gives each sample collection of a panel its own tube', function () {
    $twoHours = CollectionTime::factory()->create();
    $blood = SampleType::factory()->create();
    $urine = SampleType::factory()->create();
    $fluoride = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT03']);
    $urineVial = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT07']);
    $hormone = Department::factory()->create();
    $exam = fn (Department $department, TestItem $container, SampleType $sample, NeedleRequirement $needle = NeedleRequirement::Shared) => TestItem::factory()
        ->collection($container, $needle, sampleType: $sample)
        ->create(['department_id' => $department->id]);
    $glucose = $exam($this->biochemistry, $fluoride, $blood);
    $urineSugar = $exam($this->biochemistry, $urineVial, $urine, NeedleRequirement::None);
    $gtt = TestItem::factory()->collection(null)->panel([
        [$glucose, null, true], [$urineSugar, null, true], [$glucose, $twoHours, true], [$urineSugar, $twoHours, true],
    ])->create(['department_id' => $this->biochemistry->id]);
    $tsh = $exam($hormone, $this->redTube, $blood);
    $lipid = $exam($this->biochemistry, $this->redTube, $blood);
    $alt = $exam($this->biochemistry, $this->redTube, $blood);

    $response = addVacuette($this, ['items' => billLines([$tsh, $lipid, $alt, $gtt])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 2, 'CNT01' => 2, 'CNT03' => 2, 'CNT07' => 2]);
});

it('shares the later draw\'s needle between timed exams and gives a separate test its own', function () {
    $twoHours = CollectionTime::factory()->create();
    $afterGlucose = TestItem::factory()->collection($this->redTube, at: $twoHours)->create(['department_id' => $this->biochemistry->id]);
    $afterBreakfast = TestItem::factory()->collection($this->edta, at: $twoHours)->create(['department_id' => $this->haematology->id]);
    $special = TestItem::factory()->collection($this->edta, NeedleRequirement::Separate)->create(['department_id' => $this->haematology->id]);

    $response = addVacuette($this, ['items' => billLines([$afterGlucose, $afterBreakfast, $special])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 2, 'CNT01' => 1, 'CNT02' => 2]);
});

it('never shares a container between different sample types', function () {
    $sterile = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'CNT05']);
    [$urine, $sputum] = SampleType::factory()->count(2)->create();
    $culture = fn (SampleType $sample) => TestItem::factory()->collection($sterile, NeedleRequirement::None, sampleType: $sample)
        ->create(['department_id' => $this->biochemistry->id]);

    $response = addVacuette($this, ['items' => billLines([$culture($urine), $culture($sputum), $culture($urine)])])->assertOk();

    expect(vacuette($response))->toBe(['CNT05' => 2]);
});

it('gives the butterfly needle to a patient under 1 year', function (array $patient, string $needleCode) {
    $cbc = TestItem::factory()->collection($this->edta)->create(['department_id' => $this->haematology->id]);

    $response = addVacuette($this, ['items' => billLines([$cbc]), ...$patient])->assertOk();

    expect(vacuette($response))->toBe([$needleCode => 1, 'CNT02' => 1]);
})->with([
    '11 months old' => [fn () => ['patient_date_of_birth' => now()->subMonths(11)->toDateString()], 'NDL02'],
    'age 0 typed' => [['patient_age_years' => 0], 'NDL02'],
    'exactly 1 year old' => [fn () => ['patient_date_of_birth' => now()->subYear()->toDateString()], 'NDL01'],
]);

it('prices the needle and container lines on the quote without discount', function () {
    $cbc = TestItem::factory()->collection($this->edta)->create(['department_id' => $this->haematology->id, 'rate' => 40000]);

    $response = signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices/quote', [
        'patient_type' => 'general',
        'discount_policy_id' => DiscountPolicy::factory()->percent(25)->create()->id,
        'items' => [['test_item_id' => $cbc->id], ['test_item_id' => $this->needle->id, 'quantity' => 2], ['test_item_id' => $this->edta->id]],
    ])->assertOk();

    expect($response->json('data.items.*.discount_amount'))->toBe([10000, 0, 0])
        ->and($response->json('data.subtotal_amount'))->toBe(40000 + 2 * 2000 + 3000);
});

it('saves a bill carrying the needle and containers its tests need', function () {
    $cbc = TestItem::factory()->collection($this->edta)->create(['department_id' => $this->haematology->id]);

    saveInfantBill($this, [['test_item_id' => $cbc->id], ['test_item_id' => $this->edta->id], ['test_item_id' => $this->butterfly->id]])
        ->assertCreated()
        ->assertJsonPath('data.items.1.code', 'CNT02')
        ->assertJsonPath('data.items.2.code', 'NDL02');
});

it('refuses to save a bill whose needle and container lines differ from what its tests need', function (Closure $consumables) {
    $cbc = TestItem::factory()->collection($this->edta)->create(['department_id' => $this->haematology->id]);

    saveInfantBill($this, [['test_item_id' => $cbc->id], ...$consumables($this)])
        ->assertUnprocessable()
        ->assertJson(['code' => 'COLLECTION_ITEMS_MISMATCH']);

    $this->assertDatabaseCount('sh_billing', 0);
})->with([
    'none added' => [fn (TestCase $test): array => []],
    'adult needle for an infant' => [fn (TestCase $test): array => [['test_item_id' => $test->needle->id], ['test_item_id' => $test->edta->id]]],
    'one container too many' => [fn (TestCase $test): array => [['test_item_id' => $test->butterfly->id], ['test_item_id' => $test->edta->id, 'quantity' => 2]]],
]);

it('refuses Add Vacuette when the needle is not set up in the catalog', function () {
    $this->needle->update(['is_active' => false]);
    $cbc = TestItem::factory()->collection($this->edta)->create(['department_id' => $this->haematology->id]);

    addVacuette($this, ['items' => billLines([$cbc])])->assertConflict()->assertJson(['code' => 'COLLECTION_ITEM_MISSING']);
});
