<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\BloodBank\Enums\BloodBankAuditAction;
use Modules\BloodBank\Enums\CaseService;
use Modules\BloodBank\Models\BillableItem;
use Modules\BloodBank\Models\ComponentType;
use Modules\BloodBank\Models\PatientCase;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    enableModulesIn($this->branch, 'blood-bank');
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);

    $this->pcv = ComponentType::factory()->create(['code' => 'PCV']);
    $this->fp = ComponentType::factory()->create(['code' => 'FP']);
    $this->pcvItem = BillableItem::factory()->component($this->pcv)->create();
    $this->fpItem = BillableItem::factory()->component($this->fp)->create();
    $this->crossMatching = TestItem::factory()->bloodBank()->create();

    $this->bill = fn (array $payload): TestResponse => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson('/api/billing/invoices', [
            'idempotency_key' => (string) Str::uuid(),
            'documents' => [billDocument()],
            'patient_type' => 'general',
            'delivery_at' => now()->toIso8601String(),
            'paid_amount' => 0,
            'patient_id' => PatientMaster::factory()->create()->id,
            'referral' => ['is_self_referral' => true],
            ...$payload,
        ]);
});

it('opens one Blood Bank case from a Blood Bank bill, requesting the billed components', function () {
    $this->travelTo(now()->setDate(2026, 11, 9));

    ($this->bill)([
        'items' => [
            ['test_item_id' => $this->pcvItem->test_item_id, 'quantity' => 2],
            ['test_item_id' => $this->fpItem->test_item_id],
            ['test_item_id' => $this->crossMatching->id],
        ],
        'test_type_details' => ['care_type' => 'daycare'],
    ])->assertCreated()->assertJsonPath('data.test_types', ['blood_bank']);

    $billing = Billing::sole();
    $case = PatientCase::with('components')->sole();

    expect($case->case_no)->toBe('BC2611000001')
        ->and($case->billing_id)->toBe($billing->id)
        ->and($case->patient_master_id)->toBe($billing->patient_master_id)
        ->and($case->branch_id)->toBe($this->branch->id)
        ->and($case->care_type->value)->toBe('daycare')
        ->and($case->components->map->only(['component_type_id', 'test_item_id', 'quantity'])->all())->toBe([
            ['component_type_id' => $this->pcv->id, 'test_item_id' => $this->pcvItem->test_item_id, 'quantity' => 2],
            ['component_type_id' => $this->fp->id, 'test_item_id' => $this->fpItem->test_item_id, 'quantity' => 1],
        ])
        ->and(AuditLog::where('action', BloodBankAuditAction::CaseOpened)->sole()->new_values['invoice_no'])->toBe($billing->invoice_no);
});

it('needs "Care of" on a Blood Bank bill and saves nothing without it', function () {
    ($this->bill)(['items' => [['test_item_id' => $this->pcvItem->test_item_id]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('test_type_details.care_type');

    expect(Billing::count())->toBe(0)->and(PatientCase::count())->toBe(0);
});

it('opens no second case when the same bill form is submitted again', function () {
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'patient_id' => PatientMaster::factory()->create()->id,
        'delivery_at' => now()->toIso8601String(),
        'items' => [['test_item_id' => $this->pcvItem->test_item_id]],
        'test_type_details' => ['care_type' => 'out'],
    ];

    ($this->bill)($payload)->assertCreated();
    ($this->bill)($payload)->assertOk();

    expect(Billing::count())->toBe(1)->and(PatientCase::count())->toBe(1);
});

it('opens no case for a bill of Blood Bank charges only, such as the additional donor charge', function () {
    ($this->bill)(['items' => [['test_item_id' => TestItem::where('code', 'BB-ADDL-DONOR')->value('id')]]])
        ->assertCreated()
        ->assertJsonPath('data.test_types', ['blood_bank'])
        ->assertJsonPath('data.items.0.opens_record', false);

    ($this->bill)([
        'items' => [['test_item_id' => TestItem::factory()->bloodBankCharge()->create()->id]],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertUnprocessable()->assertJsonValidationErrors('test_type_details');

    expect(PatientCase::count())->toBe(0);
});

it('opens the case of a bill mixing Blood Bank and general items from the Blood Bank lines only', function () {
    ($this->bill)([
        'items' => [
            ['test_item_id' => TestItem::factory()->create()->id],
            ['test_item_id' => $this->pcvItem->test_item_id],
        ],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertCreated();

    expect(PatientCase::with('components')->sole()->components->map->only(['component_type_id', 'quantity'])->all())
        ->toBe([['component_type_id' => $this->pcv->id, 'quantity' => 1]]);
});

it('refuses to cancel a bill once its Blood Bank case is open, offering no Cancel', function () {
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCancel);
    $billingId = ($this->bill)([
        'items' => [['test_item_id' => $this->pcvItem->test_item_id]],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertCreated()->assertJsonMissingPath('data.allowed_actions.1')->json('data.id');

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billingId}/cancel", ['reason' => 'Patient went elsewhere'])
        ->assertConflict()
        ->assertJsonPath('code', 'INVOICE_TEST_TAKEN');

    expect(Billing::findOrFail($billingId)->status)->toBe(BillingStatus::Active);
});

it('keeps a bill\'s Blood Bank lines once its case is open, while its other exams may still be cancelled', function () {
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingItemCancel);
    $billing = Billing::findOrFail(($this->bill)([
        'items' => [
            ['test_item_id' => TestItem::factory()->create()->id],
            ['test_item_id' => $this->pcvItem->test_item_id],
        ],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertCreated()->json('data.id'));
    [$generalLineId, $bloodBankLineId] = $billing->items()->orderBy('id')->pluck('id')->all();
    $cancel = fn (int $lineId): TestResponse => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/items/cancel", ['item_ids' => [$lineId], 'reason' => 'Doctor dropped it']);

    $cancel($bloodBankLineId)->assertConflict()->assertJsonPath('code', 'INVOICE_TEST_TAKEN');
    $cancel($generalLineId)->assertOk()->assertJsonPath('data.items.0.status', 'cancelled')->assertJsonPath('data.taken_test_types', ['blood_bank']);
});

it('refuses a Blood Bank bill in a branch without a blood bank and saves nothing', function () {
    $branch = Branch::factory()->create();
    grantInBranch($this->cashier, $branch, SharedPermission::BillingCreate);

    signInToBranch($this, $this->cashier, $branch)
        ->postJson('/api/billing/invoices', [
            'idempotency_key' => (string) Str::uuid(),
            'documents' => [billDocument()],
            'patient_type' => 'general',
            'delivery_at' => now()->toIso8601String(),
            'paid_amount' => 0,
            'patient_id' => PatientMaster::factory()->create()->id,
            'referral' => ['is_self_referral' => true],
            'items' => [['test_item_id' => $this->pcvItem->test_item_id]],
            'test_type_details' => ['care_type' => 'out'],
        ])
        ->assertUnprocessable()
        ->assertJson(['code' => 'MODULE_NOT_ENABLED_FOR_BRANCH']);

    expect(Billing::count())->toBe(0)
        ->and(PatientCase::count())->toBe(0);
});

it('leaves no bill behind when the case cannot be opened', function () {
    $this->travelTo(now()->setDate(2026, 11, 9));
    PatientCase::factory()->create(['case_no' => 'BC2611000001']);

    ($this->bill)([
        'items' => [['test_item_id' => $this->pcvItem->test_item_id]],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertServerError();

    expect(Billing::whereNotNull('idempotency_key')->exists())->toBeFalse()
        ->and(PatientCase::count())->toBe(1);
});

it('requests the units an item stands for, adding up items of the same component', function () {
    $thalassemia = BillableItem::factory()->component($this->pcv)->create();
    $platelet = ComponentType::factory()->create(['code' => 'PLATELET']);
    $plateletFourToOne = BillableItem::factory()->component($platelet, unitsPerQuantity: 4)->create();

    ($this->bill)([
        'items' => [
            ['test_item_id' => $this->pcvItem->test_item_id],
            ['test_item_id' => $thalassemia->test_item_id],
            ['test_item_id' => $plateletFourToOne->test_item_id],
        ],
        'test_type_details' => ['care_type' => 'daycare'],
    ])->assertCreated();

    $case = PatientCase::with('components')->sole();

    expect($case->service)->toBe(CaseService::Transfusion)
        ->and($case->components->map->only(['component_type_id', 'quantity'])->all())->toBe([
            ['component_type_id' => $this->pcv->id, 'quantity' => 2],
            ['component_type_id' => $platelet->id, 'quantity' => 4],
        ]);
});

it('opens a procedure case for an Autologous PRP or Therapeutic Phlebotomy bill', function (CaseService $service) {
    $procedure = BillableItem::factory()->procedure($service)->create();

    ($this->bill)([
        'items' => [['test_item_id' => $procedure->test_item_id], ['test_item_id' => $this->crossMatching->id]],
        'test_type_details' => ['care_type' => 'daycare'],
    ])->assertCreated();

    $case = PatientCase::with('components')->sole();

    expect($case->service)->toBe($service)->and($case->components)->toBeEmpty();
})->with([CaseService::AutologousPrp, CaseService::TherapeuticPhlebotomy]);

it('refuses a bill mixing Blood Bank services and saves nothing', function (Closure $items) {
    ($this->bill)([
        'items' => $items->call($this),
        'test_type_details' => ['care_type' => 'daycare'],
    ])->assertUnprocessable()->assertJson(['code' => 'SERVICES_NOT_COMBINABLE']);

    expect(Billing::count())->toBe(0)->and(PatientCase::count())->toBe(0);
})->with([
    'a procedure with a component' => [fn () => [
        ['test_item_id' => BillableItem::factory()->procedure(CaseService::AutologousPrp)->create()->test_item_id],
        ['test_item_id' => $this->pcvItem->test_item_id],
    ]],
    'two procedures' => [fn () => [
        ['test_item_id' => BillableItem::factory()->procedure(CaseService::AutologousPrp)->create()->test_item_id],
        ['test_item_id' => BillableItem::factory()->procedure(CaseService::TherapeuticPhlebotomy)->create()->test_item_id],
    ]],
]);

it('keeps the patient units in storage when the storage fee is billed', function () {
    ($this->bill)([
        'items' => [
            ['test_item_id' => $this->pcvItem->test_item_id],
            ['test_item_id' => BillableItem::factory()->storageFee()->create()->test_item_id],
        ],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertCreated();

    expect(PatientCase::sole()->keeps_units_in_storage)->toBeTrue();
});
