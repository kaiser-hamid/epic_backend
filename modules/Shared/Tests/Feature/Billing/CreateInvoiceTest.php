<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);
});

/**
 * Posts a bill under the "General Patient" type with a fresh idempotency key, nothing paid and delivery later
 * today, unless the payload sets them.
 *
 * @param  array<string, mixed>  $payload
 */
function createInvoice(TestCase $test, array $payload): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'patient_type' => 'general',
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 0,
        ...$payload,
    ]);
}

it('registers a new patient and bills catalog rates, numbering the invoice per branch', function () {
    $this->travelTo(now()->setDate(2026, 10, 28));
    $cbc = TestItem::factory()->create(['rate' => 50000]);
    $xray = TestItem::factory()->create(['rate' => 120000]);
    $doctor = Doctor::factory()->create();

    $response = createInvoice($this, [
        'patient' => ['name' => 'Rahim Uddin', 'age_years' => 40, 'gender' => 'male', 'phone' => '01711000000'],
        'items' => [
            ['test_item_id' => $cbc->id, 'quantity' => 2, 'rate' => 1],
            ['test_item_id' => $xray->id],
        ],
        'referral' => ['doctor_id' => $doctor->id, 'remark' => 'Urgent'],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.invoice_no', "{$this->branch->code}2610280001")
        ->assertJsonPath('data.amount', 220000)
        ->assertJsonPath('data.patient.name', 'Rahim Uddin')
        ->assertJsonPath('data.referral.doctor.id', $doctor->id)
        ->assertJsonPath('data.items.0.rate', 50000)
        ->assertJsonPath('data.items.0.amount', 100000);

    $billing = Billing::sole();
    expect($billing->branch_id)->toBe($this->branch->id)
        ->and($billing->patient->created_by)->toBe($this->cashier->id)
        ->and(AuditLog::where('action', AuditAction::PatientRegistered)->count())->toBe(1)
        ->and(AuditLog::where('action', AuditAction::InvoiceCreated)->sole()->new_values['amount'])->toBe(220000);

    createInvoice($this, [
        'patient_id' => $billing->patient_master_id,
        'items' => [['test_item_id' => $cbc->id]],
        'referral' => ['is_self_referral' => true],
    ])->assertJsonPath('data.invoice_no', "{$this->branch->code}2610280002");
});

it('keeps a separate invoice counter for each branch', function () {
    $this->travelTo(now()->setDate(2026, 10, 28));
    $otherBranch = Branch::factory()->create();
    grantInBranch($this->cashier, $otherBranch, SharedPermission::BillingCreate);
    $payload = fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ];

    createInvoice($this, $payload())->assertJsonPath('data.invoice_no', "{$this->branch->code}2610280001");

    signInToBranch($this, $this->cashier, $otherBranch)
        ->postJson('/api/billing/invoices', [
            'idempotency_key' => (string) Str::uuid(),
            'patient_type' => 'general',
            'delivery_at' => now()->toIso8601String(),
            'paid_amount' => 0,
            ...$payload(),
        ])
        ->assertJsonPath('data.invoice_no', "{$otherBranch->code}2610280001");
});

it('restarts the branch\'s invoice counter every day', function () {
    $payload = fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ];

    $this->travelTo(now()->setDate(2026, 10, 28)->setTime(23, 59));
    createInvoice($this, $payload());
    createInvoice($this, $payload())->assertJsonPath('data.invoice_no', "{$this->branch->code}2610280002");

    $this->travelTo(now()->setDate(2026, 10, 29)->setTime(0, 1));
    createInvoice($this, $payload())->assertJsonPath('data.invoice_no', "{$this->branch->code}2610290001");
});

it('bills a returning patient without registering them again', function () {
    $patient = PatientMaster::factory()->create();

    createInvoice($this, [
        'patient_id' => $patient->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ])->assertCreated()->assertJsonPath('data.patient.id', $patient->id);

    expect(PatientMaster::count())->toBe(1);
});

it('returns 422 VALIDATION_FAILED for an invalid bill', function (Closure $payload, string $field) {
    createInvoice($this, $payload())
        ->assertUnprocessable()
        ->assertJson(['code' => 'VALIDATION_FAILED'])
        ->assertJsonValidationErrors([$field]);

    expect(Billing::count())->toBe(0);
})->with([
    'neither patient nor patient_id' => [fn () => [
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ], 'patient_id'],
    'both patient and patient_id' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'patient' => ['name' => 'Karim', 'age_years' => 30],
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ], 'patient_id'],
    'new patient without age or date of birth' => [fn () => [
        'patient' => ['name' => 'Karim'],
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ], 'patient.age_years'],
    'no items' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [],
        'referral' => ['is_self_referral' => true],
    ], 'items'],
    'inactive test item' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['is_active' => false])->id]],
        'referral' => ['is_self_referral' => true],
    ], 'items.0.test_item_id'],
    'same test item twice' => [function () {
        $testItem = TestItem::factory()->create();

        return [
            'patient_id' => PatientMaster::factory()->create()->id,
            'items' => [['test_item_id' => $testItem->id], ['test_item_id' => $testItem->id]],
            'referral' => ['is_self_referral' => true],
        ];
    }, 'items.0.test_item_id'],
    'neither doctor nor self-referral' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['remark' => 'Walk-in'],
    ], 'referral.doctor_id'],
    'doctor on a self-referral' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true, 'doctor_id' => Doctor::factory()->create()->id],
    ], 'referral.doctor_id'],
    'delivery before today' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => now()->subDay()->toIso8601String(),
    ], 'delivery_at'],
    'no delivery time sent and no test with delivery hours' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => null,
    ], 'delivery_at'],
    'urgent on a line that is not a test' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->service()->create()->id, 'delivery_status' => 'urgent']],
        'referral' => ['is_self_referral' => true],
    ], 'items.0.delivery_status'],
    'urgent delivery item billed twice' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [
            ['test_item_id' => TestItem::factory()->urgentDelivery(1, 1)->create()->id, 'quantity' => 2],
            ['test_item_id' => TestItem::factory()->create()->id, 'delivery_status' => 'urgent'],
        ],
        'referral' => ['is_self_referral' => true],
    ], 'items.0.quantity'],
]);

it('returns 403 FORBIDDEN without the billing permission', function () {
    $receptionist = User::factory()->create();
    grantInBranch($receptionist, $this->branch, SharedPermission::BillingView);

    signInToBranch($this, $receptionist, $this->branch)
        ->postJson('/api/billing/invoices', [])
        ->assertForbidden()
        ->assertJson(['code' => 'FORBIDDEN']);
});

it('saves a bill mixing Lab and Blood Bank items, each line keeping its own test type', function () {
    enableModulesIn($this->branch, 'blood-bank');
    $lab = TestItem::factory()->create();
    $bloodBank = TestItem::factory()->bloodBank()->create();

    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => $lab->id], ['test_item_id' => $bloodBank->id]],
        'referral' => ['is_self_referral' => true],
        'test_type_details' => ['care_type' => 'out'],
    ])->assertCreated()
        ->assertJsonPath('data.test_types', ['lab', 'blood_bank'])
        ->assertJsonPath('data.items.0.test_type', 'lab')
        ->assertJsonPath('data.items.1.test_type', 'blood_bank');
});

it('returns the bill already saved when the same form is submitted again, and refuses another user\'s key', function () {
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'patient' => ['name' => 'Rahim Uddin', 'age_years' => 40],
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => now()->toIso8601String(),
    ];

    $first = createInvoice($this, $payload)->assertCreated();
    createInvoice($this, $payload)->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

    expect(Billing::count())->toBe(1)->and(PatientMaster::count())->toBe(1);

    $otherCashier = User::factory()->create();
    grantInBranch($otherCashier, $this->branch, SharedPermission::BillingCreate);

    signInToBranch($this, $otherCashier, $this->branch)
        ->postJson('/api/billing/invoices', [
            ...$payload,
            'patient_type' => 'general',
            'paid_amount' => 0,
        ])
        ->assertConflict()
        ->assertJson(['code' => 'IDEMPOTENCY_KEY_REUSED']);
});

it('refuses a saved form resubmitted with different details, but takes a refused one once corrected', function () {
    $patient = PatientMaster::factory()->create();
    $testItem = TestItem::factory()->discountPercent(0)->create(['rate' => 100000]);
    $form = fn (int $paidAmount): array => [
        'idempotency_key' => '4f0c8a52-3f4e-4b8e-9a51-2d6f1c7e9b10',
        'patient_id' => $patient->id,
        'items' => [['test_item_id' => $testItem->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => '2026-12-01T18:00:00+06:00',
        'paid_amount' => $paidAmount,
    ];
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));

    createInvoice($this, $form(100001))->assertUnprocessable()->assertJson(['code' => 'PAID_AMOUNT_EXCEEDS_PAYABLE']);
    createInvoice($this, $form(100000))->assertCreated();
    createInvoice($this, $form(50000))->assertConflict()->assertJson(['code' => 'IDEMPOTENCY_KEY_MISMATCH']);

    expect(Billing::sole()->paid_amount)->toBe(100000);
});

it('uses a typed vendor invoice number, which must be unused', function () {
    $payload = fn () => [
        'invoice_no' => 'VND12345',
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
    ];

    createInvoice($this, $payload())->assertCreated()->assertJsonPath('data.invoice_no', 'VND12345');
    createInvoice($this, $payload())->assertUnprocessable()->assertJson(['code' => 'INVOICE_NO_TAKEN']);
});

it('records what was paid against the server\'s payable and when the reports will be delivered', function () {
    $testItem = TestItem::factory()->discountPercent(0)->create(['rate' => 150000]);
    $payload = fn (int $paidAmount) => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => $testItem->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => '2026-11-09T19:00:00+06:00',
        'paid_amount' => $paidAmount,
    ];
    $this->travelTo(now()->setDate(2026, 11, 9)->setTime(9, 44));

    createInvoice($this, $payload(150001))->assertUnprocessable()->assertJson(['code' => 'PAID_AMOUNT_EXCEEDS_PAYABLE']);
    expect(Billing::count())->toBe(0);

    createInvoice($this, $payload(100000))->assertCreated()
        ->assertJsonPath('data.paid_amount', 100000)
        ->assertJsonPath('data.due_amount', 50000)
        ->assertJsonPath('data.delivery_at', '2026-11-09T19:00:00+06:00');
});

it('refuses test type details on a bill that opens no module record, but takes them empty', function () {
    $bill = fn (array $details) => createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'test_type_details' => $details,
    ]);

    $bill(['care_type' => 'daycare'])->assertUnprocessable()->assertJsonValidationErrors('test_type_details');
    expect(Billing::count())->toBe(0);

    // A Lab item opens a record of its own test type but no module asks for details; the form sends {}.
    $bill([])->assertCreated();
});

it('discounts each line at the policy\'s rate for its discount group and keeps a snapshot of the rates on the bill', function () {
    $policy = DiscountPolicy::factory()->percents(['pathology_regular' => 25, 'imaging' => 10])->create(['name' => 'General Patient']);
    $cbc = TestItem::factory()->create(['rate' => 136300]);
    $xray = TestItem::factory()->discountGroup(DiscountGroup::Imaging)->create(['rate' => 100000]);
    $ungrouped = TestItem::factory()->discountGroup(null)->create(['rate' => 10000]);
    $neverDiscounted = TestItem::factory()->discountPercent(0)->create(['rate' => 10000]);

    // Net 2,122.25 is floored to 2,120: its 2.25 tk cut-off goes 1.25 + 1 to the first two exam lines.
    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => $cbc->id], ['test_item_id' => $xray->id], ['test_item_id' => $ungrouped->id], ['test_item_id' => $neverDiscounted->id]],
        'referral' => ['is_self_referral' => true],
        'discount_policy_id' => $policy->id,
    ])->assertCreated()
        ->assertJsonPath('data.patient_type.value', 'general')
        ->assertJsonPath('data.discount.name', 'General Patient')
        ->assertJsonPath('data.subtotal_amount', 256300)
        ->assertJsonPath('data.discount_amount', 44300)
        ->assertJsonPath('data.amount', 212000)
        ->assertJsonPath('data.items.0.discount_amount', 34200)
        ->assertJsonPath('data.items.0.rounding_discount_amount', 125)
        ->assertJsonPath('data.items.0.discount_percent', 25.09)
        ->assertJsonPath('data.items.1.discount_amount', 10100)
        ->assertJsonPath('data.items.1.discount_percent', 10.1)
        ->assertJsonPath('data.items.2.discount_amount', 0)
        ->assertJsonPath('data.items.3.discount_amount', 0);

    $policy->update(['pathology_regular_bp' => 5000, 'name' => 'General 50%']);

    expect(Billing::sole()->discount->only(['name', 'rates', 'amount']))
        ->toBe(['name' => 'General Patient', 'rates' => ['pathology_regular' => 2500, 'imaging' => 1000], 'amount' => 44075]);
});

it('refuses a discount policy of another patient type, or an inactive one', function (Closure $policy) {
    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'discount_policy_id' => $policy()->id,
    ])->assertUnprocessable()->assertJson(['code' => 'DISCOUNT_POLICY_NOT_ALLOWED']);

    expect(Billing::count())->toBe(0);
})->with([
    'staff policy on a general bill' => [fn () => DiscountPolicy::factory()->ofType(PatientType::Staff)->percent(65)->create()],
    'inactive' => [fn () => DiscountPolicy::factory()->percent(25)->create(['is_active' => false])],
]);

it('requires the fields of the patient type and refuses those it does not use', function (Closure $fields, string $field) {
    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        ...$fields(),
    ])->assertUnprocessable()->assertJsonValidationErrors([$field]);

    expect(Billing::count())->toBe(0);
})->with([
    'HN card without its number' => [fn () => ['patient_type' => 'hn_card'], 'hn_card_no'],
    'corporate without the patient ID' => [fn () => ['patient_type' => 'corporate', 'discount_reference_code' => 'CORP001'], 'corporate_patient_id'],
    'corporate without the corporate' => [fn () => ['patient_type' => 'corporate', 'corporate_patient_id' => 'E-7781'], 'discount_reference_code'],
    'vendor without the vendor' => [fn () => ['patient_type' => 'vendor'], 'discount_reference_code'],
    'staff without the discount employee' => [fn () => ['patient_type' => 'staff'], 'discount_employee_id'],
    'doctor without the discount doctor' => [fn () => ['patient_type' => 'doctor'], 'discount_doctor_id'],
    'HN card with a discount employee' => [fn () => ['patient_type' => 'hn_card', 'hn_card_no' => 'HN-1001', 'discount_employee_id' => User::factory()->create()->id], 'discount_employee_id'],
    'vendor with a code from another list' => [fn () => ['patient_type' => 'vendor', 'discount_reference_code' => 'CORP001'], 'discount_reference_code'],
    'general with a card number' => [fn () => ['hn_card_no' => 'HN-1001'], 'hn_card_no'],
    'general with a discount employee' => [fn () => ['discount_employee_id' => User::factory()->create()->id], 'discount_employee_id'],
]);

it('keeps the patient type\'s fields on the bill', function () {
    $employee = User::factory()->create();
    $policy = DiscountPolicy::factory()->ofType(PatientType::Staff)->percents(['pathology_regular' => 65])->create();

    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 100000])->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => 'staff',
        'discount_employee_id' => $employee->id,
        'discount_policy_id' => $policy->id,
    ])->assertCreated()
        ->assertJsonPath('data.patient_type.value', 'staff')
        ->assertJsonPath('data.discount_employee.id', $employee->id)
        ->assertJsonPath('data.amount', 35000);
});

it('refuses a corporate bill that is not paid in full', function () {
    $payload = fn (int $paidAmount) => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->discountPercent(0)->create(['rate' => 100000])->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => 'corporate',
        'discount_reference_code' => 'corp001',
        'corporate_patient_id' => 'E-7781',
        'paid_amount' => $paidAmount,
    ];

    createInvoice($this, $payload(90000))->assertUnprocessable()->assertJson(['code' => 'DUE_NOT_ALLOWED']);
    expect(Billing::count())->toBe(0);

    createInvoice($this, $payload(100000))->assertCreated()
        ->assertJsonPath('data.discount_reference', ['code' => 'CORP001', 'name' => 'Chattogram Port Logistics Ltd'])
        ->assertJsonPath('data.corporate_patient_id', 'E-7781');
});

it('lists every patient type with its fields and active discount policies', function () {
    DiscountPolicy::factory()->ofType(PatientType::Staff)->percents(['pathology_regular' => 65])->create(['name' => 'EHCL Employee & Family']);
    DiscountPolicy::factory()->ofType(PatientType::Staff)->create(['is_active' => false]);

    $types = collect(signInToBranch($this, $this->cashier, $this->branch)->getJson('/api/billing/patient-types')->assertOk()->json('data'));

    $staff = $types->firstWhere('value', 'staff');
    expect($types->pluck('value')->all())->toBe(array_column(PatientType::cases(), 'value'))
        ->and($types->firstWhere('value', 'corporate')['allows_due'])->toBeFalse()
        ->and($staff['fields'])->toBe([['field' => 'discount_employee_id', 'label' => 'Discount Reference Employee']])
        ->and($types->firstWhere('value', 'corporate')['fields'])->toBe([
            ['field' => 'discount_reference_code', 'label' => 'Corporate'],
            ['field' => 'corporate_patient_id', 'label' => 'Patient ID'],
        ])
        ->and(array_column($staff['discount_policies'], 'name'))->toBe(['EHCL Employee & Family'])
        ->and($staff['discount_policies'][0]['rates'][0])->toBe(['discount_group' => 'pathology_regular', 'label' => 'Pathology Regular', 'discount_percent' => 65]);
});

it('looks up the discount references of the patient type', function () {
    $lookup = fn (string $patientType, string $search) => signInToBranch($this, $this->cashier, $this->branch)
        ->getJson('/api/billing/discount-references/lookup?'.http_build_query(['patient_type' => $patientType, 'search' => $search]));

    $lookup('vendor', 'lab')->assertOk()->assertExactJson(['data' => [['code' => 'VND002', 'name' => 'Lab Reagent House']]]);
    $lookup('corporate', 'lab')->assertOk()->assertExactJson(['data' => []]);
    $lookup('staff', 'a')->assertOk()->assertExactJson(['data' => []]);
});

it('quotes the totals of a bill being filled in without saving it', function () {
    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson('/api/billing/invoices/quote', [
            'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 136300])->id]],
            'patient_type' => 'general',
            'discount_policy_id' => DiscountPolicy::factory()->percent(25)->create()->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.subtotal_amount', 136300)
        ->assertJsonPath('data.discount_amount', 34300)
        ->assertJsonPath('data.amount', 102000)
        ->assertJsonPath('data.items.0.discount_percent', 25.17)
        ->assertJsonPath('data.warnings', []);

    expect(Billing::count())->toBe(0);
});

it('times each exam line, defaults the bill\'s delivery to the earliest and marks the lines ready after it', function () {
    $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
    $cbc = TestItem::factory()->deliveryHours(6)->create();
    $culture = TestItem::factory()->deliveryHours(72)->create();
    $charge = TestItem::factory()->service()->create();
    $bill = fn (?string $deliveryAt) => createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => $cbc->id], ['test_item_id' => $culture->id], ['test_item_id' => $charge->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => $deliveryAt,
    ]);

    $bill(null)->assertCreated()
        ->assertJsonPath('data.delivery_at', '2026-12-05T16:00:00+06:00')
        ->assertJsonPath('data.items.0.delivery_status', 'normal')
        ->assertJsonPath('data.items.0.shows_delivery_time', false)
        ->assertJsonPath('data.items.1.delivery_at', '2026-12-08T10:00:00+06:00')
        ->assertJsonPath('data.items.1.shows_delivery_time', true)
        ->assertJsonPath('data.items.2.delivery_status', null)
        ->assertJsonPath('data.items.2.delivery_at', null);

    $bill('2026-12-08T10:00:00+06:00')->assertCreated()
        ->assertJsonPath('data.delivery_at', '2026-12-08T10:00:00+06:00')
        ->assertJsonPath('data.items.1.shows_delivery_time', false);
});

it('times an urgent line at the exam\'s urgent hours, which the bill\'s delivery follows', function () {
    $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
    $cbc = TestItem::factory()->deliveryHours(6)->create();
    $lipid = TestItem::factory()->deliveryHours(8, 3)->create();

    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [
            ['test_item_id' => $cbc->id],
            ['test_item_id' => $lipid->id, 'delivery_status' => 'urgent'],
            ['test_item_id' => TestItem::factory()->urgentDelivery(1, 1)->create()->id],
        ],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => null,
    ])->assertCreated()
        ->assertJsonPath('data.delivery_at', '2026-12-05T13:00:00+06:00')
        ->assertJsonPath('data.items.1.delivery_status', 'urgent')
        ->assertJsonPath('data.items.1.delivery_at', '2026-12-05T13:00:00+06:00')
        ->assertJsonPath('data.items.0.shows_delivery_time', true);
});

it('returns 422 URGENT_DELIVERY_MISMATCH when the urgent lines don\'t match the urgent delivery item, which the quote warns of', function (array $urgentItemRanges, int $urgentLines) {
    $items = array_map(
        fn (array $range): array => ['test_item_id' => TestItem::factory()->urgentDelivery(...$range)->create()->id],
        $urgentItemRanges,
    );

    foreach (range(1, 3) as $line) {
        $items[] = ['test_item_id' => TestItem::factory()->create()->id, 'delivery_status' => $line <= $urgentLines ? 'urgent' : 'normal'];
    }

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson('/api/billing/invoices/quote', ['items' => $items, 'patient_type' => 'general'])
        ->assertOk()
        ->assertJsonPath('data.warnings.0.code', 'URGENT_DELIVERY_MISMATCH');

    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => $items,
        'referral' => ['is_self_referral' => true],
    ])->assertUnprocessable()->assertJson(['code' => 'URGENT_DELIVERY_MISMATCH']);

    expect(Billing::count())->toBe(0);
})->with([
    'D001 with 2 urgent lines' => [[[1, 1]], 2],
    'D002 with 1 urgent line' => [[[2, 2]], 1],
    'D010 with 2 urgent lines' => [[[3, null]], 2],
    'an urgent line without an urgent delivery item' => [[], 1],
    'an urgent delivery item without an urgent line' => [[[1, 1]], 0],
    'two urgent delivery items' => [[[1, 1], [2, 2]], 3],
]);

it('takes urgent lines that match the urgent delivery item', function (array $range, int $urgentLines) {
    $items = [['test_item_id' => TestItem::factory()->urgentDelivery(...$range)->create()->id]];

    foreach (range(1, 4) as $line) {
        $items[] = ['test_item_id' => TestItem::factory()->create()->id, 'delivery_status' => $line <= $urgentLines ? 'urgent' : 'normal'];
    }

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson('/api/billing/invoices/quote', ['items' => $items, 'patient_type' => 'general'])
        ->assertOk()
        ->assertJsonPath('data.warnings', []);
})->with([
    'D001 with 1' => [[1, 1], 1],
    'D002 with 2' => [[2, 2], 2],
    'D010 with 3' => [[3, null], 3],
    'D010 with 4' => [[3, null], 4],
]);
