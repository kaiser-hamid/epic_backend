<?php

use Illuminate\Support\Str;
use Modules\Lab\Enums\LabPermission;
use Modules\Lab\Enums\LabPrintDocumentType;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Printing\Models\PrintLog;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

/**
 * Bills Lipid + ALT (one red tube) and a 2-sample GTT (a fluoride tube fasting and one 2 hours after glucose), and
 * returns the bill's tubes: red, fasting, 2-hour.
 *
 * @return array{0: LabOrder, 1: LabSample, 2: LabSample, 3: LabSample}
 */
function billTubes(TestCase $test): array
{
    $needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create();
    $redTube = TestItem::factory()->consumable(ConsumableRole::Container)->create();
    $fluoride = TestItem::factory()->consumable(ConsumableRole::Container)->create();
    $biochemistry = Department::factory()->create();
    $exam = fn (TestItem $tube) => TestItem::factory()->collection($tube)->create(['department_id' => $biochemistry->id]);
    $test->lipid = $exam($redTube);
    $test->alt = $exam($redTube);
    $glucose = $exam($fluoride);
    $gtt = TestItem::factory()->collection(null)
        ->panel([[$glucose, null, true], [$glucose, CollectionTime::factory()->create(['minutes_after' => 120]), true]])
        ->create(['department_id' => $biochemistry->id]);

    grantInBranch($cashier = User::factory()->create(), $test->branch, SharedPermission::BillingCreate);
    signInToBranch($test, $cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 0,
        'patient_id' => PatientMaster::factory()->create()->id,
        'referral' => ['is_self_referral' => true],
        'items' => array_map(fn (array $line): array => ['test_item_id' => $line[0]->id, 'quantity' => $line[1]], [
            [$test->lipid, 1], [$test->alt, 1], [$gtt, 1], [$needle, 2], [$redTube, 1], [$fluoride, 2],
        ]),
    ])->assertCreated();

    $order = LabOrder::sole();
    $tubeOf = fn (TestItem $part, bool $later = false): LabSample => LabSample::query()
        ->whereHas('tests', fn ($query) => $query->where('part_item_id', $part->id))
        ->where(fn ($query) => $later ? $query->whereNotNull('collection_time_id') : $query->whereNull('collection_time_id'))
        ->sole();

    return [$order, $tubeOf($test->lipid), $tubeOf($glucose), $tubeOf($glucose, later: true)];
}

beforeEach(function () {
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

it('collects the fasting tubes now and leaves the 2-hour tube pending, due 2 hours after the first draw', function () {
    $this->travelTo(now()->setDateTime(2026, 12, 21, 8, 30));
    $invoiceNo = Billing::sole()->invoice_no;

    ($this->session)()->getJson("/api/lab/sample-collection?invoice_no={$invoiceNo}")
        ->assertOk()
        ->assertJsonPath('data.invoice.invoice_no', $invoiceNo)
        ->assertJsonPath('data.samples.*.lab_no', [$this->redTube->lab_no, $this->fasting->lab_no, $this->twoHours->lab_no]);

    $collected = ($this->collect)([$this->redTube, $this->fasting])
        ->assertCreated()
        ->assertJsonPath('data.samples.*.status', ['collected', 'collected', 'pending'])
        ->assertJsonPath('data.samples.2.due_at', '2026-12-21T10:30:00+06:00')
        ->assertJsonPath('data.samples.2.label_command', null);

    expect($collected->json('data.samples.0.label_command'))->toContain($this->redTube->lab_no)
        ->and(PrintLog::where('document_type', LabPrintDocumentType::SampleLabel)->count())->toBe(2);

    ($this->session)()->getJson('/api/lab/samples?filter[status]=pending')
        ->assertOk()
        ->assertJsonPath('data.*.lab_no', [$this->twoHours->lab_no])
        ->assertJsonPath('data.0.invoice_no', $invoiceNo);
});

it('gives a resubmitted Collect its tubes back without a second label, but refuses collecting a tube again', function () {
    $key = (string) Str::uuid();

    ($this->collect)([$this->redTube], $key)->assertCreated();
    ($this->collect)([$this->redTube], $key)->assertCreated()->assertJsonPath('data.samples.0.status', 'collected');
    ($this->collect)([$this->redTube])->assertConflict()->assertJson(['code' => 'LAB_SAMPLE_NOT_PENDING']);

    expect(PrintLog::count())->toBe(1);
});

it('reprints a tube\'s label only with a reason', function () {
    ($this->collect)([$this->redTube])->assertCreated();
    $print = fn (array $payload) => ($this->session)()->postJson("/api/lab/orders/{$this->order->id}/sample-labels", ['sample_ids' => [$this->redTube->id], ...$payload]);

    $print([])->assertJson(['code' => 'REPRINT_REASON_REQUIRED']);
    expect($print(['reprint_reason' => 'Label smudged'])->assertOk()->json('data.samples.0.label_command'))->toContain($this->redTube->lab_no)
        ->and(PrintLog::count())->toBe(2);
});

it('splits exams off a pending tube onto a new LAB No, keeping one in the tube and the bill unchanged', function () {
    $split = fn (LabSample $sample, TestItem ...$parts) => ($this->session)()->postJson("/api/lab/samples/{$sample->id}/split", [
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

it('keeps a bill\'s tubes to its own branch', function () {
    $otherBranch = Branch::factory()->create();
    grantInBranch($this->phlebotomist, $otherBranch, ...LabPermission::cases());
    $elsewhere = signInToBranch($this, $this->phlebotomist, $otherBranch);

    $elsewhere->getJson('/api/lab/sample-collection?lab_no='.$this->redTube->lab_no)->assertNotFound()->assertJson(['code' => 'LAB_ORDER_NOT_FOUND']);
    $elsewhere->postJson("/api/lab/orders/{$this->order->id}/samples/collect", ['idempotency_key' => (string) Str::uuid(), 'sample_ids' => [$this->redTube->id]])
        ->assertForbidden();
    $elsewhere->getJson('/api/lab/samples')->assertOk()->assertJsonCount(0, 'data');
});
