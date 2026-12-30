<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Lab\Enums\LabPermission;
use Modules\Lab\Enums\LabPrintDocumentType;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Database\Seeders\BarcodeLabelSeeder;
use Modules\Shared\Printing\Models\PrintLog;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

/**
 * @param  list<array{0: TestItem, 1: int}>  $lines  item and quantity
 */
function billLines(TestCase $test, array $lines): LabOrder
{
    grantInBranch($cashier = User::factory()->create(), $test->branch, SharedPermission::BillingCreate);
    signInToBranch($test, $cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 0,
        'patient_id' => PatientMaster::factory()->create()->id,
        'referral' => ['is_self_referral' => true],
        'items' => array_map(fn (array $line): array => ['test_item_id' => $line[0]->id, 'quantity' => $line[1]], $lines),
    ])->assertCreated();

    return LabOrder::query()->latest('id')->firstOrFail();
}

/**
 * Bills Lipid + ALT (one red tube) and a 2-sample GTT (a fluoride tube fasting and one 2 hours after glucose), and
 * returns the bill's tubes: red, fasting, 2-hour.
 *
 * @return array{0: LabOrder, 1: LabSample, 2: LabSample, 3: LabSample}
 */
function billTubes(TestCase $test): array
{
    $needle = TestItem::factory()->consumable(ConsumableType::Needle)->create();
    $redTube = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $fluoride = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $biochemistry = Department::factory()->create();
    $exam = fn (TestItem $tube) => TestItem::factory()->collection([$tube, $needle])->create(['department_id' => $biochemistry->id]);
    $test->lipid = $exam($redTube);
    $test->alt = $exam($redTube);
    $glucose = $exam($fluoride);
    $gtt = TestItem::factory()
        ->panel([[$glucose, 1, true], [$glucose, 2, true]])
        ->create(['department_id' => $biochemistry->id]);

    $order = billLines($test, [[$test->lipid, 1], [$test->alt, 1], [$gtt, 1], [$needle, 2], [$redTube, 1], [$fluoride, 2]]);
    $tubeOf = fn (TestItem $part, bool $later = false): LabSample => LabSample::query()
        ->whereHas('tests', fn ($query) => $query->where('part_item_id', $part->id))
        ->where('sequence', $later ? 2 : 1)
        ->sole();

    return [$order, $tubeOf($test->lipid), $tubeOf($glucose), $tubeOf($glucose, later: true)];
}

beforeEach(function () {
    $this->seed(BarcodeLabelSeeder::class);
    $this->branch = Branch::factory()->create();
    enableModulesIn($this->branch, 'lab');
    $this->phlebotomist = User::factory()->create();
    grantInBranch($this->phlebotomist, $this->branch, ...LabPermission::cases());
    [$this->order, $this->redTube, $this->fasting, $this->twoHours] = billTubes($this);
    $this->session = fn () => signInToBranch($this, $this->phlebotomist, $this->branch);
    $this->collect = fn (array $samples, ?string $key = null) => ($this->session)()->postJson("/api/lab/orders/{$this->order->id}/samples/collect", [
        'idempotency_key' => $key ?? (string) Str::uuid(),
        'sample_ids' => array_map(fn (LabSample $sample): int => $sample->id, $samples),
    ]);
});

it('collects the fasting tubes now and leaves the 2-hour tube not collected', function () {
    $invoiceNo = Billing::sole()->invoice_no;
    $altReadyAt = now()->addDays(2)->startOfMinute();
    Billing::sole()->items()->where('test_item_id', $this->alt->id)->update(['delivery_at' => $altReadyAt]);
    Billing::sole()->items()->where('test_item_id', $this->lipid->id)->update(['delivery_at' => null]);

    ($this->session)()->getJson("/api/lab/sample-collection?invoice_no={$invoiceNo}")
        ->assertOk()
        ->assertJsonPath('data.invoice.invoice_no', $invoiceNo)
        ->assertJsonPath('data.samples.*.lab_no', [$this->redTube->lab_no, $this->fasting->lab_no, $this->twoHours->lab_no])
        ->assertJsonPath('data.samples.*.sequence', [1, 1, 2])
        ->assertJsonPath('data.samples.0.tests.*.delivery_at', [null, $altReadyAt->toIso8601String()]);

    $collected = ($this->collect)([$this->redTube, $this->fasting])
        ->assertCreated()
        ->assertJsonPath('data.samples.*.status', ['collected', 'collected', 'not_collected'])
        ->assertJsonPath('data.samples.2.label_command', null);

    expect($collected->json('data.samples.0.label_command'))->toContain($this->redTube->lab_no)
        ->and(PrintLog::where('document_type', LabPrintDocumentType::SampleLabel)->count())->toBe(2);

    ($this->session)()->getJson('/api/lab/samples?filter[status]=not_collected')
        ->assertOk()
        ->assertJsonPath('data.*.lab_no', [$this->twoHours->lab_no])
        ->assertJsonPath('data.0.invoice_no', $invoiceNo);
});

it('prints the LAB No, the full invoice no, the exams on two lines and the patient on a tube label', function (array $shortNames, string $firstLine, string $secondLine, int $fontHeight) {
    PatientMaster::sole()->update(['gender' => Gender::Female, 'date_of_birth' => null, 'age_years' => 50, 'age_months' => null, 'age_days' => null]);
    $this->lipid->update(['name' => 'TSH', 'short_name' => $shortNames[0]]);
    $this->alt->update(['short_name' => $shortNames[1]]);
    $this->travelTo(now()->addDay()->setTime(20, 30));

    $command = ($this->collect)([$this->redTube])->assertCreated()->json('data.samples.0.label_command');

    expect(preg_replace('/^AT,\d+,(\d+),\d+,/m', 'AT,x,$1,w,', $command))
        ->toContain("BQ,50,20,2,6,69,0,0,{$this->redTube->lab_no}\r\n")
        ->toContain(',0,0,0,0,'.Billing::sole()->invoice_no."|{$this->redTube->lab_no}\r\n")
        ->toContain("AT,x,116,w,{$fontHeight},0,0,0,0,{$firstLine}\r\n")
        ->toContain("AT,x,142,w,{$fontHeight},0,0,0,0,{$secondLine}\r\n")
        ->toContain('AT,x,178,w,14,0,0,0,0,F-50Y '.now()->format('d/m/Y')." 08:30 PM\r\n");
})->with([
    'all on the first line' => [['LIPID PROF', 'SGPT/TP'], 'LIPID PROF,SGPT/TP', '', 24],
    'an exam without a short name prints its name' => [[null, 'ALT'], 'TSH,ALT', '', 25],
    'the exam that does not fit moves down whole' => [['LIPID PROFILE', 'SGPT (ALT)'], 'LIPID PROFILE', 'SGPT (ALT)', 25],
    'an exam longer than the line breaks between words' => [['COMPLETE BLOOD COUNT', 'ALT'], 'COMPLETE BLOOD', 'COUNT,ALT', 25],
    'exams longer than both lines print smaller' => [['CREATININE CLEARANCE', 'THYROID STIMULATING HRM'], 'CREATININE CLEARANCE', 'THYROID STIMULATING HRM', 17],
    'exams too long for the smallest print are cut' => [['COMPLETE BLOOD COUNT (CBC) WITH FILM', 'THYROID STIMULATING HORMONE RECEPTOR ANTIBODY'], 'COMPLETE BLOOD COUNT (CBC) WITH FILM', 'THYROID STIMULATING HORMONE RECEPT...', 11],
    'a word longer than the smallest print runs on' => [[str_repeat('L', 40), 'ALT'], str_repeat('L', 37), 'LLL,ALT', 11],
]);

it('gives a resubmitted Collect its tubes back without a second label, but refuses collecting a tube again', function () {
    $key = (string) Str::uuid();

    ($this->collect)([$this->redTube], $key)->assertCreated();
    ($this->collect)([$this->redTube], $key)->assertCreated()->assertJsonPath('data.samples.0.status', 'collected');
    ($this->collect)([$this->redTube])->assertConflict()->assertJson(['code' => 'LAB_SAMPLE_NOT_PENDING']);

    expect(PrintLog::count())->toBe(1);
});

it('collects a tube whose label was already printed without asking for a reason', function () {
    app(PrintLogger::class)->record(LabPrintDocumentType::SampleLabel, $this->redTube, $this->phlebotomist);

    $collected = ($this->collect)([$this->redTube, $this->fasting])
        ->assertCreated()
        ->assertJsonPath('data.samples.*.status', ['collected', 'collected', 'not_collected']);

    expect($collected->json('data.samples.0.label_command'))->toContain($this->redTube->lab_no)
        ->and(PrintLog::orderBy('id')->pluck('is_reprint')->all())->toBe([false, true, false]);
});

it('reprints a tube\'s label only with a reason', function () {
    ($this->collect)([$this->redTube])->assertCreated();
    $print = fn (array $payload) => ($this->session)()->postJson("/api/lab/orders/{$this->order->id}/sample-labels", ['sample_ids' => [$this->redTube->id], ...$payload]);

    $print([])->assertJson(['code' => 'REPRINT_REASON_REQUIRED']);
    expect($print(['reprint_reason' => 'Label smudged'])->assertOk()->json('data.samples.0.label_command'))->toContain($this->redTube->lab_no)
        ->and(PrintLog::count())->toBe(2);
});

it('prints no label when one of the chosen tubes is not collected yet', function () {
    ($this->collect)([$this->redTube])->assertCreated();
    $print = fn (LabSample ...$samples) => ($this->session)()->postJson("/api/lab/orders/{$this->order->id}/sample-labels", [
        'sample_ids' => array_column($samples, 'id'),
        'reprint_reason' => 'Label smudged',
    ]);

    $print($this->fasting)->assertConflict()->assertJson(['code' => 'LAB_SAMPLE_NOT_COLLECTED']);
    $print($this->redTube, $this->fasting)->assertConflict()->assertJson(['code' => 'LAB_SAMPLE_NOT_COLLECTED']);

    expect(PrintLog::count())->toBe(1);
});

it('splits exams off a pending tube onto a new LAB No, keeping one in the tube and the bill unchanged', function () {
    $split = fn (LabSample $sample, TestItem ...$parts) => ($this->session)()->postJson("/api/lab/orders/{$sample->lab_order_id}/samples/split", [
        'test_ids' => LabTest::where('lab_sample_id', $sample->id)->whereIn('part_item_id', array_map(fn (TestItem $part): int => $part->id, $parts))->pluck('id')->all(),
    ]);
    $billItems = Billing::sole()->items()->count();

    $split($this->redTube, $this->alt)->assertOk();

    $altTube = LabTest::where('part_item_id', $this->alt->id)->sole()->sample;
    expect($altTube->id)->not->toBe($this->redTube->id)
        ->and($altTube->split_from_id)->toBe($this->redTube->id)
        ->and($altTube->lab_no)->not->toBe($this->redTube->lab_no)
        ->and(Billing::sole()->items()->count())->toBe($billItems);

    $split($this->redTube, $this->lipid)->assertUnprocessable()->assertJson(['code' => 'LAB_SPLIT_LEAVES_NO_TEST']);

    ($this->collect)([$altTube])->assertCreated();
    $split($altTube->refresh(), $this->alt)->assertConflict()->assertJson(['code' => 'LAB_SAMPLE_NOT_PENDING']);
});

it('splits several tubes at once: each one\'s chosen exams onto one new LAB No, leaving a wholly chosen tube alone', function () {
    $needle = TestItem::factory()->consumable(ConsumableType::Needle)->create();
    $exams = fn (TestItem $tube, int $count) => TestItem::factory()->count($count)->collection([$tube, $needle])->create(['department_id' => Department::factory()->create()->id])->all();
    $hormoneTube = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $hematologyTube = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    $hormone = $exams($hormoneTube, 5);
    $hematology = $exams($hematologyTube, 3);
    $order = billLines($this, array_map(fn (TestItem $item): array => [$item, 1], [...$hormone, ...$hematology, $needle, $hormoneTube, $hematologyTube]));
    $split = fn (TestItem ...$chosen) => ($this->session)()->postJson("/api/lab/orders/{$order->id}/samples/split", [
        'test_ids' => $order->tests()->whereIn('test_item_id', array_column($chosen, 'id'))->pluck('id')->all(),
    ]);
    $ids = fn (TestItem ...$items): array => array_column($items, 'id');
    $tubes = fn (TestResponse $response): array => array_map(fn (array $sample): array => array_column(array_column($sample['tests'], 'exam'), 'id'), $response->json('data.samples'));
    [$hormoneLabNo, $hematologyLabNo] = $order->samples->pluck('lab_no')->all();

    $first = $split($hormone[0], $hormone[1], $hematology[0])->assertOk()
        ->assertJsonPath('data.samples.*.split_from_lab_no', [null, null, $hormoneLabNo, $hematologyLabNo]);

    expect($tubes($first))->toBe([
        $ids($hormone[2], $hormone[3], $hormone[4]),
        $ids($hematology[1], $hematology[2]),
        $ids($hormone[0], $hormone[1]),
        $ids($hematology[0]),
    ])->and(array_unique($first->json('data.samples.*.lab_no')))->toHaveCount(4);

    $second = $split($hormone[2], $hematology[1], $hematology[2])->assertOk();

    expect($tubes($second))->toBe([
        $ids($hormone[3], $hormone[4]),
        $ids($hematology[1], $hematology[2]),
        $ids($hormone[0], $hormone[1]),
        $ids($hematology[0]),
        $ids($hormone[2]),
    ]);
});

it('splits nothing when one of the chosen tubes was collected meanwhile', function () {
    $fastingGlucose = $this->fasting->tests()->sole();
    ($this->collect)([$this->fasting])->assertCreated();
    $samples = LabSample::count();

    ($this->session)()->postJson("/api/lab/orders/{$this->order->id}/samples/split", [
        'test_ids' => [LabTest::where('part_item_id', $this->alt->id)->sole()->id, $fastingGlucose->id],
    ])->assertConflict()->assertJson(['code' => 'LAB_SAMPLE_NOT_PENDING']);

    expect(LabSample::count())->toBe($samples);
});

it('lists an invoice once, to the user who collected its tubes only, while others still print its labels', function () {
    $colleague = User::factory()->create();
    grantInBranch($colleague, $this->branch, ...LabPermission::cases());
    $asColleague = fn () => signInToBranch($this, $colleague, $this->branch);
    ($this->collect)([$this->redTube, $this->fasting])->assertCreated();

    $list = fn (string $query = '') => ($this->session)()->getJson("/api/lab/collected-invoices{$query}")->assertOk();
    $list()->assertJsonPath('data.*.invoice_no', [Billing::sole()->invoice_no])->assertJsonPath('meta.row_count', 1);
    $list('?filter[lab_no]='.$this->fasting->lab_no)->assertJsonCount(1, 'data');
    $list('?filter[lab_no]='.$this->twoHours->lab_no)->assertJsonCount(0, 'data');
    $list('?filter[collected_to]='.now()->subDay()->toDateString())->assertJsonCount(0, 'data');

    $asColleague()->getJson('/api/lab/collected-invoices')->assertOk()->assertJsonCount(0, 'data');
    $asColleague()->postJson("/api/lab/orders/{$this->order->id}/sample-labels", ['sample_ids' => [$this->redTube->id], 'reprint_reason' => 'Label torn'])->assertOk();
});

it('keeps a bill\'s tubes to its own branch', function () {
    $otherBranch = Branch::factory()->create();
    grantInBranch($this->phlebotomist, $otherBranch, ...LabPermission::cases());
    $elsewhere = signInToBranch($this, $this->phlebotomist, $otherBranch);

    $elsewhere->getJson('/api/lab/sample-collection?lab_no='.$this->redTube->lab_no)->assertNotFound()->assertJson(['code' => 'LAB_ORDER_NOT_FOUND']);
    $elsewhere->postJson("/api/lab/orders/{$this->order->id}/samples/collect", ['idempotency_key' => (string) Str::uuid(), 'sample_ids' => [$this->redTube->id]])
        ->assertForbidden();
    $elsewhere->postJson("/api/lab/orders/{$this->order->id}/samples/split", ['test_ids' => [LabTest::where('part_item_id', $this->alt->id)->sole()->id]])
        ->assertForbidden();
    $elsewhere->getJson('/api/lab/samples')->assertOk()->assertJsonCount(0, 'data');
});
