<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Files\Contracts\FileStore;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Files\Services\DiskFileStore;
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
        'documents' => [billDocument()],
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
        'referral' => ['doctor_id' => $doctor->id],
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
            'documents' => [billDocument()],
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

    expect(Billing::count())->toBe(0)
        ->and(Storage::disk(StoredFile::DISK)->allFiles())->toBeEmpty();
})->with([
    'no photo of the prescription' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => [],
    ], 'documents'],
    'more than 5 photos' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => array_map(fn (): UploadedFile => billDocument(), range(1, 6)),
    ], 'documents'],
    'a PDF named as a photo' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => [billDocument(), UploadedFile::fake()->createWithContent('scan.jpg', "%PDF-1.4\n%âãÏÓ\n1 0 obj\n<<>>\nendobj\n")],
    ], 'documents.1'],
    'a photo too small to read' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => [UploadedFile::fake()->image('tiny.jpg', 200, 120)],
    ], 'documents.0'],
    'a photo over 5 MB' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => [billDocument()->size(5_121)],
    ], 'documents.0'],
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
        'referral' => ['is_self_referral' => false],
    ], 'referral.doctor_id'],
    'doctor on a self-referral' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true, 'doctor_id' => Doctor::factory()->create()->id],
    ], 'referral.doctor_id'],
    'second doctor on a self-referral' => [fn () => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true, 'second_doctor_id' => Doctor::factory()->create()->id],
    ], 'referral.second_doctor_id'],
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

it('keeps the prescription photos in order under the bill\'s date and lowercase invoice no', function () {
    $this->travelTo(now()->setDate(2026, 10, 29)->setTime(11, 0));

    $response = createInvoice($this, [
        'invoice_no' => 'VND12345',
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => [billDocument(), UploadedFile::fake()->image('page-2.png', 900, 1600), billDocument()],
    ])->assertCreated();

    $documents = Billing::sole()->documents;
    $disk = Storage::disk(StoredFile::DISK);

    expect($documents)->toHaveCount(3)
        ->and($documents->pluck('pivot.position')->all())->toBe([1, 2, 3])
        ->and($documents[0]->path)->toMatch('#^prescription/2026/10/29/vnd12345/110000-[a-z0-9]{8}\.jpg$#')
        ->and($documents[1]->path)->toMatch('#^prescription/2026/10/29/vnd12345/110000-[a-z0-9]{8}\.png$#')
        ->and($documents[1]->mime_type)->toBe('image/png')
        ->and($documents->pluck('uploaded_by')->unique()->all())->toBe([$this->cashier->id])
        ->and($disk->allFiles())->toHaveCount(3);
    $response->assertJsonPath('data.document_urls', $documents->map(fn (StoredFile $file): string => $disk->url($file->path))->all());
});

it('deletes the photos already written when the bill cannot be saved', function () {
    // The disk fails on the second photo, after the first is written.
    $this->app->bind(FileStore::class, fn ($app): FileStore => new class($app->make(DiskFileStore::class)) implements FileStore
    {
        private int $puts = 0;

        public function __construct(private readonly FileStore $disk) {}

        public function put(UploadedFile $upload, string $directory, User $uploadedBy): StoredFile
        {
            if (++$this->puts === 2) {
                throw new RuntimeException('Disk full.');
            }

            return $this->disk->put($upload, $directory, $uploadedBy);
        }

        public function discard(StoredFile $file): void
        {
            $this->disk->discard($file);
        }

        public function read(StoredFile $file): ?string
        {
            return $this->disk->read($file);
        }
    });

    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'documents' => [billDocument(), billDocument()],
    ])->assertServerError();

    expect(Billing::count())->toBe(0)
        ->and(StoredFile::count())->toBe(0)
        ->and(Storage::disk(StoredFile::DISK)->allFiles())->toBeEmpty();
});

it('saves a bill posted as multipart form data, the way the bill form sends it with its photo', function () {
    enableModulesIn($this->branch, 'blood-bank');
    $lab = TestItem::factory()->create();
    $bloodBank = TestItem::factory()->bloodBank()->create();

    // Every value arrives as a string: booleans as 1 / 0, and an empty optional as "" (null after the middleware).
    signInToBranch($this, $this->cashier, $this->branch)
        ->withHeader('Accept', 'application/json')
        ->post('/api/billing/invoices', [
            'idempotency_key' => (string) Str::uuid(),
            'patient' => ['title' => '', 'name' => 'Rahim Uddin', 'age_years' => '40', 'phone' => '', 'address' => ''],
            'items' => [
                ['test_item_id' => (string) $lab->id, 'quantity' => '1'],
                ['test_item_id' => (string) $bloodBank->id, 'quantity' => '1'],
            ],
            'referral' => ['is_self_referral' => '1'],
            'patient_type' => 'general',
            'remarks' => '',
            'delivery_at' => now()->toIso8601String(),
            'payment_method' => 'cash',
            'paid_amount' => '0',
            'test_type_details' => ['care_type' => 'out'],
            'documents' => [billDocument()],
        ])
        ->assertCreated()
        ->assertJsonPath('data.test_types', ['lab', 'blood_bank'])
        ->assertJsonPath('data.remarks', null)
        ->assertJsonPath('data.patient.name', 'Rahim Uddin');

    expect(StoredFile::count())->toBe(1);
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

    expect(Billing::count())->toBe(1)->and(PatientMaster::count())->toBe(1)
        // The resubmitted photo is not stored again.
        ->and(StoredFile::count())->toBe(1)
        ->and(Storage::disk(StoredFile::DISK)->allFiles())->toHaveCount(1);

    $otherCashier = User::factory()->create();
    grantInBranch($otherCashier, $this->branch, SharedPermission::BillingCreate);

    signInToBranch($this, $otherCashier, $this->branch)
        ->postJson('/api/billing/invoices', [
            ...$payload,
            'patient_type' => 'general',
            'paid_amount' => 0,
            'documents' => [billDocument()],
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

    // The refused bill keeps no photo.
    expect(StoredFile::count())->toBe(1)
        ->and(Storage::disk(StoredFile::DISK)->allFiles())->toBe([StoredFile::sole()->path]);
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

    // The cash taken is the bill's first payment in the ledger.
    expect(BillingPayment::query()->sole())
        ->kind->toBe(BillingPaymentKind::Initial)
        ->method->toBe(PaymentMethod::Cash)
        ->amount->toBe(100000)
        ->received_by->toBe($this->cashier->id);
});

it('records an Other Payment with its provider and transaction id, which only it takes, leaving the rest due', function () {
    $testItem = TestItem::factory()->discountPercent(0)->create(['rate' => 150000]);
    $payload = fn (array $payment) => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => $testItem->id]],
        'referral' => ['is_self_referral' => true],
        'paid_amount' => 100000,
        ...$payment,
    ];

    createInvoice($this, $payload(['payment_method' => 'other']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payment_provider', 'transaction_id']);
    createInvoice($this, $payload(['payment_method' => 'other', 'payment_provider' => 'bkash', 'transaction_id' => 'BK1', 'paid_amount' => 0]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['paid_amount']);
    createInvoice($this, $payload(['payment_method' => 'cash', 'payment_provider' => 'bkash', 'transaction_id' => 'BK1']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payment_provider', 'transaction_id']);
    expect(Billing::count())->toBe(0);

    createInvoice($this, $payload(['payment_method' => 'other', 'payment_provider' => 'bkash', 'transaction_id' => 'BK9X4T2Q']))
        ->assertCreated()
        ->assertJsonPath('data.payment_method', 'other')
        ->assertJsonPath('data.payment_status', 'due')
        ->assertJsonPath('data.due_amount', 50000)
        ->assertJsonPath('data.allowed_actions', ['print', 'cancel']);

    expect(BillingPayment::query()->sole())
        ->method->toBe(PaymentMethod::Other)
        ->provider->toBe(PaymentProvider::Bkash)
        ->transaction_id->toBe('BK9X4T2Q')
        ->amount->toBe(100000);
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

it('gives a General bill sent without a policy General Patient, and makes other types that offer one pick it', function () {
    DiscountPolicy::factory()->percents(['pathology_regular' => 25])->create(['code' => DiscountPolicy::GENERAL, 'name' => 'General Patient']);
    DiscountPolicy::factory()->ofType(PatientType::Doctor)->percent(50)->create();
    $bill = fn (array $fields) => createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 40000])->id]],
        'referral' => ['is_self_referral' => true],
        ...$fields,
    ]);

    $bill([])->assertCreated()->assertJsonPath('data.discount.name', 'General Patient')->assertJsonPath('data.amount', 30000);
    $bill(['patient_type' => 'doctor'])->assertUnprocessable()->assertJsonValidationErrors('discount_policy_id');
    // A type offering no active policy is billed without a discount.
    $bill(['patient_type' => 'vendor'])->assertCreated()->assertJsonPath('data.discount', null);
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
    'general with a card number' => [fn () => ['hn_card_no' => 'HN-1001'], 'hn_card_no'],
    'a reference for a discount without one' => [fn () => ['discount_policy_id' => DiscountPolicy::factory()->percent(25)->create()->id, 'discount_reference_id' => 1], 'discount_reference_id'],
    'no reference for a discount that needs one' => [fn () => [
        'patient_type' => 'lab_to_lab',
        'discount_policy_id' => DiscountPolicy::factory()->ofType(PatientType::LabToLab)->percent(30)->withReference(DiscountReferenceType::Lab)->create()->id,
    ], 'discount_reference_id'],
    'no amount for a custom discount' => [fn () => ['discount_policy_id' => DiscountPolicy::factory()->custom()->create()->id], 'custom_discount_amount'],
    'an amount for a discount with rates' => [fn () => ['discount_policy_id' => DiscountPolicy::factory()->percent(25)->create()->id, 'custom_discount_amount' => 10000], 'custom_discount_amount'],
    'both amount and percent' => [fn () => ['discount_policy_id' => DiscountPolicy::factory()->custom()->create()->id, 'custom_discount_amount' => 10000, 'custom_discount_rate_bp' => 1000], 'custom_discount_amount'],
]);

it('refuses a disabled patient type, which the list still shows greyed out', function () {
    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => 'hospital_staff',
    ])->assertUnprocessable()->assertJson(['code' => 'PATIENT_TYPE_INACTIVE']);

    expect(Billing::count())->toBe(0);
});

it('links the bill to the record its discount is given for, refusing an inactive one', function () {
    $policy = DiscountPolicy::factory()->ofType(PatientType::LabToLab)->percent(30)->withReference(DiscountReferenceType::Lab)->create(['name' => 'Lab to Lab']);
    $lab = Lab::factory()->create(['code' => 'LAB001', 'name' => 'Chattogram Diagnostic Lab']);
    $closedLab = Lab::factory()->inactive()->create();
    $bill = fn (int $referenceId) => createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 100000])->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => 'lab_to_lab',
        'discount_policy_id' => $policy->id,
        'discount_reference_id' => $referenceId,
    ]);

    $bill($closedLab->id)->assertUnprocessable()->assertJson(['code' => 'DISCOUNT_REFERENCE_NOT_FOUND']);
    expect(Billing::count())->toBe(0);

    $id = $bill($lab->id)->assertCreated()
        ->assertJsonPath('data.amount', 70000)
        ->assertJsonPath('data.discount.reference', [
            'type' => 'lab', 'code_label' => 'Lab Code', 'name_label' => 'Lab Name', 'code' => 'LAB001', 'name' => 'Chattogram Diagnostic Lab',
        ])
        ->json('data.id');

    expect(Billing::findOrFail($id)->discountReference->is($lab))->toBeTrue()
        ->and($lab->discountedBills()->pluck('id')->all())->toBe([$id]);
});

it('gives a discount for an entry of the policy\'s marketing list, found by code and linked to the bill', function (PatientType $patientType, DiscountReferenceType $type, Closure $entry) {
    $policy = DiscountPolicy::factory()->ofType($patientType)->percent(30)->withReference($type)->create();
    $record = $entry();
    Lab::factory()->create(['code' => $record->code.'X']);

    signInToBranch($this, $this->cashier, $this->branch)
        ->getJson('/api/billing/discount-references/lookup?'.http_build_query(['discount_policy_id' => $policy->id, 'search' => $record->code]))
        ->assertOk()
        ->assertExactJson(['data' => [['id' => $record->id, 'code' => $record->code, 'name' => $record->name]]]);

    $id = createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 100000])->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => $patientType->value,
        'discount_policy_id' => $policy->id,
        'discount_reference_id' => $record->id,
        'paid_amount' => 70000,
    ])->assertCreated()->assertJsonPath('data.discount.reference.code', $record->code)->json('data.id');

    expect(Billing::findOrFail($id)->discountReference->is($record))->toBeTrue();
})->with([
    'corporate' => [PatientType::Corporate, DiscountReferenceType::Corporate, fn () => Corporate::factory()->create()],
    'vendor' => [PatientType::Vendor, DiscountReferenceType::Vendor, fn () => Vendor::factory()->create()],
    'sister concern' => [PatientType::SisterConcern, DiscountReferenceType::SisterConcern, fn () => SisterConcern::factory()->create()],
    'director / shareholder' => [PatientType::Director, DiscountReferenceType::DirectorShareholder, fn () => DirectorShareholder::factory()->director()->create()],
]);

it('searches the policy\'s references by code or name for the bill form, an exact code first', function () {
    $labPolicy = DiscountPolicy::factory()->ofType(PatientType::LabToLab)->withReference(DiscountReferenceType::Lab)->create();
    Lab::factory()->create(['code' => 'LAB001', 'name' => 'Chattogram Diagnostic Lab']);
    $agrabad = Lab::factory()->create(['code' => 'LAB002', 'name' => 'Agrabad Lab']);
    SpecialDoctorWard::factory()->create(['code' => 'SDW001', 'name' => 'Lab Ward']);
    $lookup = fn (int $policyId, string $search) => signInToBranch($this, $this->cashier, $this->branch)
        ->getJson('/api/billing/discount-references/lookup?'.http_build_query(['discount_policy_id' => $policyId, 'search' => $search]));

    $lookup($labPolicy->id, 'lab002')->assertOk()->assertJsonPath('data.0', ['id' => $agrabad->id, 'code' => 'LAB002', 'name' => 'Agrabad Lab']);
    expect($lookup($labPolicy->id, 'agrabad')->json('data.*.code'))->toBe(['LAB002'])
        ->and($lookup($labPolicy->id, 'LAB009')->assertOk()->json('data'))->toBe([]);
    $lookup(DiscountPolicy::factory()->create()->id, 'LAB001')->assertUnprocessable()->assertJsonValidationErrors('discount_policy_id');
});

it('gives a staff discount for an active staff account, found by employee id or name', function () {
    $policy = DiscountPolicy::factory()->ofType(PatientType::Staff)->percent(50)->withReference(DiscountReferenceType::Staff)->create();
    $karim = User::factory()->create(['employee_id' => 'EMP-0101', 'name' => 'Abdul Karim']);
    $halim = User::factory()->inactive()->create(['employee_id' => 'EMP-0102', 'name' => 'Abdul Halim']);
    $lookup = fn (string $search) => signInToBranch($this, $this->cashier, $this->branch)
        ->getJson('/api/billing/discount-references/lookup?'.http_build_query(['discount_policy_id' => $policy->id, 'search' => $search]));

    expect($lookup('abdul')->assertOk()->json('data'))->toBe([['id' => $karim->id, 'code' => 'EMP-0101', 'name' => 'Abdul Karim']])
        ->and($lookup('emp-0101')->json('data.*.name'))->toBe(['Abdul Karim']);

    $bill = fn (User $staff) => createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 100000])->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => 'staff',
        'discount_policy_id' => $policy->id,
        'discount_reference_id' => $staff->id,
    ]);
    $bill($halim)->assertUnprocessable()->assertJson(['code' => 'DISCOUNT_REFERENCE_NOT_FOUND']);
    $id = $bill($karim)->assertCreated()->assertJsonPath('data.discount.reference.code', 'EMP-0101')
        ->assertJsonPath('data.discount.reference.name', 'Abdul Karim')
        ->json('data.id');

    expect(Billing::findOrFail($id)->discountReference->is($karim))->toBeTrue();
});

it('shares a typed discount over every test line in proportion to its amount, the floor to 10 taka coming after', function (array $typed) {
    $policy = DiscountPolicy::factory()->ofType(PatientType::General)->custom()->needsApproval(DiscountApproval::Requested)->create();
    $cbc = TestItem::factory()->create(['rate' => 60000]);
    $xray = TestItem::factory()->create(['rate' => 40000]);
    $neverDiscounted = TestItem::factory()->discountPercent(0)->create(['rate' => 10000]);
    $urgent = TestItem::factory()->urgentDelivery(1, 1)->create(['rate' => 5000]);
    $payload = [
        'items' => [['test_item_id' => $cbc->id, 'delivery_status' => 'urgent'], ['test_item_id' => $xray->id], ['test_item_id' => $neverDiscounted->id], ['test_item_id' => $urgent->id]],
        'patient_type' => 'general',
        'discount_policy_id' => $policy->id,
        ...$typed,
    ];

    // 12.35 % of the 1,000 tk the two discountable tests cover is 123.50 tk: 74.50 + 49 by line amount. Net 1,026.50
    // floors to 1,020, its 6.50 tk cut-off shared by the two discountable tests (3.50 + 3); the Discount Not Allowed
    // test takes none.
    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices/quote', $payload)->assertOk()
        ->assertJsonPath('data.custom_discount', ['amount' => 12350, 'percent' => 12.35, 'base_amount' => 100000])
        ->assertJsonPath('data.discount_policy.requires_approval', true);

    createInvoice($this, ['patient_id' => PatientMaster::factory()->create()->id, 'referral' => ['is_self_referral' => true], ...$payload])
        ->assertCreated()
        ->assertJsonPath('data.items.0.discount_amount', 7450 + 350)
        ->assertJsonPath('data.items.1.discount_amount', 4900 + 300)
        ->assertJsonPath('data.items.2.discount_amount', 0)
        ->assertJsonPath('data.items.3.discount_amount', 0)
        ->assertJsonPath('data.amount', 102000)
        ->assertJsonPath('data.discount.amount', 12350)
        ->assertJsonPath('data.discount.approval_status', 'pending')
        ->assertJsonPath('data.discount.requested_amount', 12350);
})->with([
    'as an amount' => [['custom_discount_amount' => 12350]],
    'as a percent' => [['custom_discount_rate_bp' => 1235]],
]);

it('refuses a typed discount larger than the tests it covers', function () {
    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 50000])->id]],
        'referral' => ['is_self_referral' => true],
        'discount_policy_id' => DiscountPolicy::factory()->custom()->create()->id,
        'custom_discount_amount' => 50100,
    ])->assertUnprocessable()->assertJsonValidationErrors('custom_discount_amount');
});

it('refuses a corporate bill that is not paid in full', function () {
    $payload = fn (int $paidAmount) => [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->discountPercent(0)->create(['rate' => 100000])->id]],
        'referral' => ['is_self_referral' => true],
        'patient_type' => 'corporate',
        'paid_amount' => $paidAmount,
        'remarks' => 'ID card checked',
    ];

    createInvoice($this, $payload(90000))->assertUnprocessable()->assertJson(['code' => 'DUE_NOT_ALLOWED']);
    expect(Billing::count())->toBe(0);

    createInvoice($this, $payload(100000))->assertCreated()->assertJsonPath('data.remarks', 'ID card checked');
});

it('lists every patient type in dropdown order, disabled ones greyed out, with the active discount policies', function () {
    DiscountPolicy::factory()->ofType(PatientType::Staff)->percents(['pathology_regular' => 65])->withReference(DiscountReferenceType::Staff)
        ->needsApproval(DiscountApproval::Staff)->create(['name' => 'EHCL Employee & Family']);
    DiscountPolicy::factory()->ofType(PatientType::Staff)->create(['is_active' => false]);
    DiscountPolicy::factory()->ofType(PatientType::HnCard)->percent(10)->create();

    $types = collect(signInToBranch($this, $this->cashier, $this->branch)->getJson('/api/billing/patient-types')->assertOk()->json('data'));

    $staff = $types->firstWhere('value', 'staff');
    expect($types->pluck('value')->all())->toBe([
        'general', 'staff', 'doctor', 'corporate', 'lab_to_lab', 'sister_concern', 'vendor', 'special_doctor',
        'director', 'hospital_staff', 'hn_card',
    ])
        ->and($types->where('is_active', false)->pluck('value')->all())->toBe(['hospital_staff', 'hn_card'])
        ->and($types->firstWhere('value', 'hn_card')['discount_policies'])->toBe([])
        ->and($types->firstWhere('value', 'corporate')['allows_due'])->toBeFalse()
        ->and($staff['fields'])->toBe([])
        ->and(array_column($staff['discount_policies'], 'name'))->toBe(['EHCL Employee & Family'])
        ->and($staff['discount_policies'][0])->toMatchArray([
            'is_custom' => false,
            'reference' => ['type' => 'staff', 'code_label' => 'Employee Code', 'name_label' => 'Employee Name'],
            'requires_approval' => true,
        ])
        ->and($staff['discount_policies'][0]['rates'][0])->toBe(['discount_group' => 'pathology_regular', 'label' => 'Pathology Regular', 'discount_percent' => 65]);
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

it('rounds a line\'s delivery time up to the next quarter hour', function (string $billedAt, string $deliveryAt) {
    $this->travelTo(now()->setDate(2026, 12, 5)->setTimeFromTimeString($billedAt));

    createInvoice($this, [
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [['test_item_id' => TestItem::factory()->deliveryHours(6)->create()->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => null,
    ])->assertCreated()->assertJsonPath('data.items.0.delivery_at', $deliveryAt);
})->with([
    'a few minutes past' => ['15:09:00', '2026-12-05T21:15:00+06:00'],
    'seconds past a quarter' => ['15:15:20', '2026-12-05T21:30:00+06:00'],
    'on a quarter hour' => ['15:45:00', '2026-12-05T21:45:00+06:00'],
]);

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
    'DC050 with 2 urgent lines' => [[[1, 1]], 2],
    'DC100 with 1 urgent line' => [[[2, 2]], 1],
    'DC150 with 2 urgent lines' => [[[3, null]], 2],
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
    'DC050 with 1' => [[1, 1], 1],
    'DC100 with 2' => [[2, 2], 2],
    'DC150 with 3' => [[3, null], 3],
    'DC150 with 4' => [[3, null], 4],
]);
