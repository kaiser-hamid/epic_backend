<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Lab\Enums\LabAuditAction;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    enableModulesIn($this->branch, 'lab');
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCreate, SharedPermission::BillingItemAdd, SharedPermission::BillingItemCancel, SharedPermission::BillingCancel);

    $this->needle = TestItem::factory()->consumable(ConsumableType::Needle)->create();
    $this->redTube = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $this->fluoride = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $this->urineVial = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $blood = SampleType::factory()->create();
    $urine = SampleType::factory()->create();
    $this->biochemistryPage = ReportGroup::factory()->create(['report_header' => 'BIOCHEMISTRY REPORT']);
    $biochemistry = Department::factory()->create();
    $exam = fn (Department $department, TestItem $tube, SampleType $sample, bool $needle = true) => TestItem::factory()
        ->collection($needle ? [$tube, $this->needle] : [$tube], sampleType: $sample)
        ->state(['department_id' => $department->id]);

    $this->tsh = $exam(Department::factory()->create(), $this->redTube, $blood)->create(['short_name' => 'TSH']);
    $this->lipid = $exam($biochemistry, $this->redTube, $blood)->reportGroup($this->biochemistryPage)->create();
    $this->alt = $exam($biochemistry, $this->redTube, $blood)->reportGroup($this->biochemistryPage)->create();
    $this->creatinine = $exam($biochemistry, $this->redTube, $blood)->reportGroup($this->biochemistryPage)->create();
    $glucose = $exam($biochemistry, $this->fluoride, $blood)->create();
    $urineSugar = $exam($biochemistry, $this->urineVial, $urine, needle: false)->create();
    $this->gtt = TestItem::factory()->panel([
        [$glucose, 1, true], [$urineSugar, 1, true], [$glucose, 2, true], [$urineSugar, 2, true],
    ])->create(['department_id' => $biochemistry->id]);
});

/**
 * Bills the exams with the needles and tubes they need (`$vacuette`: test item => quantity).
 *
 * @param  list<TestItem>  $exams
 * @param  array<int, array{0: TestItem, 1: int}>  $vacuette
 */
function labBill(mixed $test, array $exams, array $vacuette): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 0,
        'patient_id' => PatientMaster::factory()->create()->id,
        'referral' => ['is_self_referral' => true],
        'items' => [
            ...array_map(fn (TestItem $exam): array => ['test_item_id' => $exam->id], $exams),
            ...array_map(fn (array $line): array => ['test_item_id' => $line[0]->id, 'quantity' => $line[1]], $vacuette),
        ],
    ]);
}

/**
 * TSH + Lipid + ALT + GTT-2 (the second screenshot): 2 needles, a red tube for TSH and one for Lipid and ALT, and a
 * fluoride tube and urine vial at each of GTT's two sequences.
 */
function screenshotBill(mixed $test): Billing
{
    labBill($test, [$test->tsh, $test->lipid, $test->alt, $test->gtt], [
        [$test->needle, 2], [$test->redTube, 2], [$test->fluoride, 2], [$test->urineVial, 2],
    ])->assertCreated();

    return Billing::with('items')->latest('id')->firstOrFail();
}

it('opens the bill\'s lab order with a LAB No for every tube it billed and a page per report', function () {
    $this->travelTo(now()->setDate(2026, 12, 21));
    $billing = screenshotBill($this);

    $order = LabOrder::with(['samples.tests', 'reports.tests'])->sole();
    $tubeOf = fn (TestItem $exam) => LabTest::where('part_item_id', $exam->id)->sole()->lab_sample_id;
    $pageOf = fn (TestItem $exam) => LabTest::where('test_item_id', $exam->id)->pluck('lab_report_id')->unique()->all();

    expect($order->billing_id)->toBe($billing->id)
        ->and($order->samples->pluck('lab_no')->all())->toBe(['26122100001', '26122100002', '26122100003', '26122100004', '26122100005', '26122100006'])
        ->and($order->samples->countBy('tube_item_id')->all())->toBe([$this->redTube->id => 2, $this->fluoride->id => 2, $this->urineVial->id => 2])
        ->and($order->samples->pluck('sequence')->all())->toBe([1, 1, 1, 1, 2, 2])
        ->and($tubeOf($this->lipid))->toBe($tubeOf($this->alt))
        ->and($tubeOf($this->tsh))->not->toBe($tubeOf($this->lipid))
        ->and($order->reports)->toHaveCount(3)
        ->and($pageOf($this->lipid))->toBe($pageOf($this->alt))
        ->and($order->reports->firstWhere('report_group_id', $this->biochemistryPage->id)->report_header)->toBe('BIOCHEMISTRY REPORT')
        ->and($pageOf($this->gtt))->toHaveCount(1)
        ->and(LabTest::where('test_item_id', $this->gtt->id)->count())->toBe(4)
        ->and(AuditLog::where('action', LabAuditAction::OrderOpened)->sole()->new_values['lab_nos'])->toHaveCount(6);
});

it('gives each exam whose sample the patient brings its own LAB No, billing no tube', function () {
    $histopathology = Department::factory()->create();
    [$biopsy, $specimen] = TestItem::factory()->count(2)->collection([])->create(['department_id' => $histopathology->id]);

    labBill($this, [$biopsy, $specimen], [])->assertCreated();

    expect(LabSample::pluck('tube_item_id')->all())->toBe([null, null]);
});

it('gives an exam a LAB No for each tube it lists', function () {
    $culture = TestItem::factory()->collection([$this->redTube, $this->urineVial])->create();

    labBill($this, [$culture], [[$this->redTube, 1], [$this->urineVial, 1]])->assertCreated();

    expect(LabSample::pluck('tube_item_id')->all())->toBe([$this->redTube->id, $this->urineVial->id])
        ->and(LabTest::where('part_item_id', $culture->id)->pluck('lab_sample_id')->unique())->toHaveCount(2);
});

it('leaves an exam with nothing to collect out of Lab', function () {
    $calculated = TestItem::factory()->collection([$this->redTube, $this->needle])->reportGroup($this->biochemistryPage)
        ->create(['collection_times' => null]);

    labBill($this, [$calculated], [])->assertCreated();

    expect(LabOrder::count())->toBe(0);

    labBill($this, [$this->tsh, $calculated], [[$this->needle, 1], [$this->redTube, 1]])->assertCreated();

    expect(LabTest::pluck('part_item_id')->all())->toBe([$this->tsh->id])
        ->and(LabOrder::sole()->reports()->count())->toBe(1);
});

it('puts an added exam in a new tube on its group\'s page', function () {
    $billing = screenshotBill($this);

    signInToBranch($this, $this->cashier, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/items", [
        'idempotency_key' => (string) Str::uuid(),
        'items' => [['test_item_id' => $this->creatinine->id], ['test_item_id' => $this->needle->id], ['test_item_id' => $this->redTube->id]],
        'paid_amount' => 0,
    ])->assertOk();

    $creatinine = LabTest::where('part_item_id', $this->creatinine->id)->sole();

    expect(LabSample::count())->toBe(7)
        ->and($creatinine->sample->tests)->toHaveCount(1)
        ->and($creatinine->lab_report_id)->toBe(LabTest::where('part_item_id', $this->lipid->id)->sole()->lab_report_id);
});

it('lets Exam Cancel take off a pending exam but not one whose tube is collected, nor Order Cancel the bill', function () {
    $billing = screenshotBill($this);
    $lineOf = fn (TestItem $exam): int => $billing->items->firstWhere('test_item_id', $exam->id)->id;
    $session = signInToBranch($this, $this->cashier, $this->branch);
    LabTest::where('part_item_id', $this->tsh->id)->sole()->sample->update(['status' => LabSampleStatus::Collected]);

    $session->getJson("/api/billing/invoices/{$billing->id}")->assertOk()->assertJsonPath('data.taken_item_ids', [$lineOf($this->tsh)]);
    $session->postJson("/api/billing/invoices/{$billing->id}/items/cancel", ['item_ids' => [$lineOf($this->tsh)], 'reason' => 'Not needed'])
        ->assertConflict()->assertJson(['code' => 'INVOICE_TEST_TAKEN']);
    $session->postJson("/api/billing/invoices/{$billing->id}/cancel", ['reason' => 'Wrong patient'])->assertJson(['code' => 'INVOICE_TEST_TAKEN']);

    $session->postJson("/api/billing/invoices/{$billing->id}/items/cancel", ['item_ids' => [$lineOf($this->alt)], 'reason' => 'Not needed'])->assertOk();

    $lipidTube = LabTest::where('part_item_id', $this->lipid->id)->sole()->sample;
    expect(LabTest::where('part_item_id', $this->alt->id)->sole()->status->value)->toBe('cancelled')
        ->and($lipidTube->status)->toBe(LabSampleStatus::NotCollected)
        ->and($lipidTube->tests()->where('status', 'active')->count())->toBe(1);
});

it('opens nothing for a branch whose lab still runs on the vendor system', function () {
    $this->branch->modules()->delete();

    screenshotBill($this);

    expect(LabOrder::count())->toBe(0);
});
