<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);

    $this->needle = TestItem::factory()->consumable(ConsumableType::Needle)->create(['code' => 'NDL01', 'rate' => 2000]);
    $this->butterfly = TestItem::factory()->consumable(ConsumableType::Needle, isChild: true)->create(['code' => 'NDL02', 'rate' => 5000]);
    $this->edta = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT02', 'rate' => 3000]);
    $this->redTube = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT01', 'rate' => 3000]);
    $this->needles = [$this->needle, $this->butterfly];
    $this->haematology = Department::factory()->create();
    $this->biochemistry = Department::factory()->create();
});

/**
 * Add Vacuette: the needles and tubes for the bill's lines.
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

it('gives one shared needle and one tube per department and tube type, and none for a sample the patient brings', function () {
    $exam = fn (Department $department, array $serviceItems, bool $individually = false) => TestItem::factory()
        ->collection($serviceItems, $individually)
        ->create(['department_id' => $department->id]);
    $exams = [
        $exam($this->haematology, [$this->edta, ...$this->needles]),
        $exam($this->haematology, [$this->edta, ...$this->needles]),
        $exam($this->biochemistry, [$this->edta, ...$this->needles]),
        $exam($this->biochemistry, [$this->redTube, ...$this->needles]),
        $exam($this->biochemistry, [$this->redTube, ...$this->needles], individually: true),
        $exam($this->haematology, []),
    ];

    $response = addVacuette($this, ['items' => billLines([...$exams, $this->needle])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 1, 'CNT02' => 2, 'CNT01' => 2])
        ->and($response->json('data.0.kind'))->toBe('consumable');
});

it('shares a listed tube and needle with the bill\'s other exams, unless the exam collects that one individually', function () {
    $exam = fn (bool $ownTube = false, bool $ownNeedle = false) => TestItem::factory()
        ->collection([$this->edta, ...$this->needles], $ownTube, ownNeedle: $ownNeedle)
        ->create(['department_id' => $this->haematology->id]);
    [$cbc, $esr, $ownTube, $ownNeedle] = [$exam(), $exam(), $exam(ownTube: true), $exam(ownNeedle: true)];

    $response = addVacuette($this, ['items' => [
        ['test_item_id' => $cbc->id],
        ['test_item_id' => $esr->id],
        ['test_item_id' => $ownTube->id, 'quantity' => 2],
        ['test_item_id' => $ownNeedle->id, 'quantity' => 2],
    ]])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 1 + 2, 'CNT02' => 1 + 2]);
});

it('adds one needle per collection time even when the bill\'s exams list different needles', function () {
    $thinNeedle = TestItem::factory()->consumable(ConsumableType::Needle)->create(['code' => 'NDL03']);
    $esr = TestItem::factory()->collection([$this->edta, $thinNeedle])->create(['department_id' => $this->haematology->id]);
    $lipid = TestItem::factory()->collection([$this->redTube, $this->needle])->create(['department_id' => $this->biochemistry->id]);

    $response = addVacuette($this, ['items' => billLines([$esr, $lipid])])->assertOk();

    expect(vacuette($response))->toBe(['NDL03' => 1, 'CNT02' => 1, 'CNT01' => 1]);
});

it('takes a needle per collection sequence and gives each sample collection of a panel its own tube', function () {
    $blood = SampleType::factory()->create();
    $urine = SampleType::factory()->create();
    $fluoride = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT03']);
    $urineVial = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT07']);
    $hormone = Department::factory()->create();
    $exam = fn (Department $department, array $serviceItems, SampleType $sample) => TestItem::factory()
        ->collection($serviceItems, sampleType: $sample)
        ->create(['department_id' => $department->id]);
    $glucose = $exam($this->biochemistry, [$fluoride, ...$this->needles], $blood);
    $urineSugar = $exam($this->biochemistry, [$urineVial], $urine);
    $gtt = TestItem::factory()->panel([
        [$glucose, 1, true], [$urineSugar, 1, true], [$glucose, 2, true], [$urineSugar, 2, true],
    ])->create(['department_id' => $this->biochemistry->id]);
    $tsh = $exam($hormone, [$this->redTube, ...$this->needles], $blood);
    $lipid = $exam($this->biochemistry, [$this->redTube, ...$this->needles], $blood);
    $alt = $exam($this->biochemistry, [$this->redTube, ...$this->needles], $blood);

    $response = addVacuette($this, ['items' => billLines([$tsh, $lipid, $alt, $gtt])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 2, 'CNT01' => 2, 'CNT03' => 2, 'CNT07' => 2]);
});

it('shares the later draw\'s needle between timed exams and gives a separate test its own', function () {
    $afterGlucose = TestItem::factory()->collection([$this->redTube, ...$this->needles])->drawnAt(2)->create(['department_id' => $this->biochemistry->id]);
    $afterBreakfast = TestItem::factory()->collection([$this->edta, ...$this->needles])->drawnAt(2)->create(['department_id' => $this->haematology->id]);
    $special = TestItem::factory()->collection([$this->edta, ...$this->needles], ownNeedle: true)->create(['department_id' => $this->haematology->id]);

    $response = addVacuette($this, ['items' => billLines([$afterGlucose, $afterBreakfast, $special])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 2, 'CNT01' => 1, 'CNT02' => 2]);
});

it('collects an exam without active sample collections at each of its collection times', function () {
    $fasting = TestItem::factory()->collection([$this->redTube, ...$this->needles])->create(['department_id' => $this->biochemistry->id]);
    $twice = TestItem::factory()->collection([$this->redTube, ...$this->needles])->drawnAt(2)->create(['department_id' => $this->biochemistry->id]);
    $twice->collections()->update(['is_active' => false]);

    $response = addVacuette($this, ['items' => billLines([$fasting, $twice])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 2, 'CNT01' => 2]);
});

it('bills each listed tube and its own needle at every collection time (legacy GTT-3)', function () {
    $fluoride = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT03']);
    $urineVial = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT07']);
    $gtt = TestItem::factory()
        ->collection([$fluoride, ...$this->needles, $urineVial], individually: true, ownNeedle: true)
        ->create(['department_id' => $this->biochemistry->id, 'collection_times' => 3]);

    $response = addVacuette($this, ['items' => billLines([$gtt])])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 3, 'CNT03' => 3, 'CNT07' => 3]);
});

it('never shares a tube between different sample types', function () {
    $sterile = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT05']);
    [$urine, $sputum] = SampleType::factory()->count(2)->create();
    $culture = fn (SampleType $sample) => TestItem::factory()->collection([$sterile], sampleType: $sample)
        ->create(['department_id' => $this->biochemistry->id]);

    $response = addVacuette($this, ['items' => billLines([$culture($urine), $culture($sputum), $culture($urine)])])->assertOk();

    expect(vacuette($response))->toBe(['CNT05' => 2]);
});

it('gives the listed butterfly needle to a patient under 1 year', function (array $patient, string $needleCode) {
    $cbc = TestItem::factory()->collection([$this->edta, ...$this->needles])->create(['department_id' => $this->haematology->id]);

    $response = addVacuette($this, ['items' => billLines([$cbc]), ...$patient])->assertOk();

    expect(vacuette($response))->toBe([$needleCode => 1, 'CNT02' => 1]);
})->with([
    '11 months old' => [fn () => ['patient_date_of_birth' => now()->subMonths(11)->toDateString()], 'NDL02'],
    'age 0 typed' => [['patient_age_years' => 0], 'NDL02'],
    'exactly 1 year old' => [fn () => ['patient_date_of_birth' => now()->subYear()->toDateString()], 'NDL01'],
]);

it('gives an infant the adult needle when the exam lists no child needle', function () {
    $cbc = TestItem::factory()->collection([$this->edta, $this->needle])->create(['department_id' => $this->haematology->id]);

    $response = addVacuette($this, ['items' => billLines([$cbc]), 'patient_age_years' => 0])->assertOk();

    expect(vacuette($response))->toBe(['NDL01' => 1, 'CNT02' => 1]);
});

it('adds no needle or tube to the bill for an exam without an active default service or with nothing to collect', function (Closure $exam) {
    $exam = $exam($this);

    expect(addVacuette($this, ['items' => billLines([$exam])])->assertOk()->json('data'))->toBe([]);

    saveInfantBill($this, [['test_item_id' => $exam->id]])
        ->assertCreated()
        ->assertJsonCount(1, 'data.items');
})->with([
    'nothing listed, collected twice' => [fn (TestCase $test): TestItem => TestItem::factory()->create(['collection_times' => 2])],
    'only inactive items listed' => [function (TestCase $test): TestItem {
        $exam = TestItem::factory()->collection([$test->edta, ...$test->needles])->create();
        $exam->serviceItems()->update(['is_active' => false]);

        return $exam;
    }],
    'a panel listing items whose sample collections list none' => [fn (TestCase $test): TestItem => TestItem::factory()
        ->collection([$test->edta, ...$test->needles])
        ->panel([[TestItem::factory()->create()], [TestItem::factory()->create(), 2]])
        ->create()],
    'items listed, no Number of Collection Time' => [fn (TestCase $test): TestItem => TestItem::factory()
        ->collection([$test->edta, ...$test->needles])
        ->create(['collection_times' => null])],
]);

it('prices the needle and tube lines on the quote without discount', function () {
    $cbc = TestItem::factory()->collection([$this->edta, ...$this->needles])->create(['department_id' => $this->haematology->id, 'rate' => 40000]);

    $response = signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices/quote', [
        'patient_type' => 'general',
        'discount_policy_id' => DiscountPolicy::factory()->percent(25)->create()->id,
        'items' => [['test_item_id' => $cbc->id], ['test_item_id' => $this->needle->id, 'quantity' => 2], ['test_item_id' => $this->edta->id]],
    ])->assertOk();

    expect($response->json('data.items.*.discount_amount'))->toBe([10000, 0, 0])
        ->and($response->json('data.subtotal_amount'))->toBe(40000 + 2 * 2000 + 3000);
});

it('saves a bill carrying the needle and tubes its tests need', function () {
    $cbc = TestItem::factory()->collection([$this->edta, ...$this->needles])->create(['department_id' => $this->haematology->id]);

    saveInfantBill($this, [['test_item_id' => $cbc->id], ['test_item_id' => $this->edta->id], ['test_item_id' => $this->butterfly->id]])
        ->assertCreated()
        ->assertJsonPath('data.items.1.code', 'CNT02')
        ->assertJsonPath('data.items.2.code', 'NDL02');
});

it('refuses to save a bill whose needle and tube lines differ from what its tests need', function (Closure $consumables) {
    $cbc = TestItem::factory()->collection([$this->edta, ...$this->needles])->create(['department_id' => $this->haematology->id]);

    saveInfantBill($this, [['test_item_id' => $cbc->id], ...$consumables($this)])
        ->assertUnprocessable()
        ->assertJson(['code' => 'COLLECTION_ITEMS_MISMATCH']);

    $this->assertDatabaseCount('sh_billing', 0);
})->with([
    'none added' => [fn (TestCase $test): array => []],
    'adult needle for an infant' => [fn (TestCase $test): array => [['test_item_id' => $test->needle->id], ['test_item_id' => $test->edta->id]]],
    'one tube too many' => [fn (TestCase $test): array => [['test_item_id' => $test->butterfly->id], ['test_item_id' => $test->edta->id, 'quantity' => 2]]],
]);

it('refuses Add Vacuette when a needle the exam lists is no longer active', function () {
    $cbc = TestItem::factory()->collection([$this->edta, ...$this->needles])->create(['department_id' => $this->haematology->id]);
    $this->needle->update(['is_active' => false]);

    addVacuette($this, ['items' => billLines([$cbc])])->assertConflict()->assertJson(['code' => 'COLLECTION_ITEM_MISSING']);
});
