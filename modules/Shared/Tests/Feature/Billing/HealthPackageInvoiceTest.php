<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\HealthPackageGender;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate, SharedPermission::BillingItemAdd, SharedPermission::BillingItemCancel, SharedPermission::BillingDiscountChange);

    $this->needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create(['rate' => 2_000]);
    $this->edta = TestItem::factory()->consumable(ConsumableRole::Container)->create(['rate' => 3_000]);
    $this->cbc = TestItem::factory()->collection($this->edta)->create(['rate' => 50_000]);
    $this->esr = TestItem::factory()->collection($this->edta)->create(['rate' => 30_000]);
    $this->xray = TestItem::factory()->create(['rate' => 70_000]);
    $this->doctor = Doctor::factory()->create();
});

/**
 * Exams 1,500 tk + needle and tube 50 tk = 1,550 tk today, sold at 1,205 tk, ready 24 hours after billing.
 *
 * @param  array<string, mixed>  $attributes
 */
function executiveCheckup(TestCase $test, array $attributes = []): HealthPackage
{
    return HealthPackage::factory()
        ->withItems([$test->cbc, $test->esr, $test->xray, $test->needle, $test->edta])
        ->create(['name' => 'Executive Checkup', 'package_price' => 120_500, 'delivery_hours' => 24, ...$attributes]);
}

/**
 * Saves a Health Package Entry bill as the cashier: a new male patient, the doctor, nothing paid, no photo.
 *
 * @param  array<string, mixed>  $payload
 */
function billPackage(TestCase $test, HealthPackage $package, array $payload = []): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/health-package-invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'health_package_id' => $package->id,
        'patient' => ['name' => 'Rahim Uddin', 'age_years' => 40, 'gender' => 'male', 'phone' => '01711000000'],
        'referral' => ['doctor_id' => $test->doctor->id],
        'paid_amount' => 0,
        ...$payload,
    ]);
}

it('bills the package at its price exactly, the discount shared by the exams at today\'s rates, ready after its hours', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
    $package = executiveCheckup($this);

    $response = billPackage($this, $package, ['paid_amount' => 50_000])->assertCreated()
        ->assertJsonPath('data.patient_type.value', 'health_package')
        ->assertJsonPath('data.health_package.name', 'Executive Checkup')
        ->assertJsonPath('data.subtotal_amount', 155_000)
        ->assertJsonPath('data.discount_amount', 34_500)
        ->assertJsonPath('data.amount', 120_500)
        ->assertJsonPath('data.due_amount', 70_500)
        ->assertJsonPath('data.discount', null)
        ->assertJsonPath('data.delivery_at', now()->addHours(24)->toIso8601String());

    // 345 tk over the exams 500 : 300 : 700; the needle and tube keep their full rate.
    expect(array_column($response->json('data.items'), 'discount_amount'))->toBe([11_500, 6_900, 16_100, 0, 0])
        ->and(Billing::sole()->health_package_id)->toBe($package->id);
});

it('follows a catalog rate change in the discount, never in what the patient pays', function () {
    $package = executiveCheckup($this);
    $this->xray->update(['rate' => 90_000]);

    billPackage($this, $package)->assertCreated()
        ->assertJsonPath('data.subtotal_amount', 175_000)
        ->assertJsonPath('data.discount_amount', 54_500)
        ->assertJsonPath('data.amount', 120_500);
});

it('bills a package only to a patient of its gender', function () {
    $package = executiveCheckup($this, ['gender' => HealthPackageGender::Female]);

    billPackage($this, $package)->assertJsonValidationErrors(['health_package_id' => 'Executive Checkup is for Female patients only.']);

    $patient = PatientMaster::factory()->create(['gender' => 'female']);
    billPackage($this, $package, ['patient' => null, 'patient_id' => $patient->id])->assertCreated();
});

it('refuses a package that can\'t be billed today', function (Closure $breakIt) {
    $package = executiveCheckup($this);
    $breakIt($this, $package);

    billPackage($this, $package)->assertUnprocessable()->assertJsonPath('code', 'HEALTH_PACKAGE_NOT_BILLABLE');
    expect(Billing::count())->toBe(0);
})->with([
    'inactive' => [fn (TestCase $test, HealthPackage $package) => $package->update(['is_active' => false])],
    'an item deactivated' => [fn (TestCase $test) => $test->esr->update(['is_active' => false])],
    'priced above today\'s total' => [fn (TestCase $test) => $test->xray->update(['rate' => 30_000])],
]);

it('locks a package bill against Exam Cancel, Post Exam Add and Post Order Discount', function () {
    $billing = Billing::findOrFail(billPackage($this, executiveCheckup($this))->assertCreated()->json('data.id'));
    $client = signInToBranch($this, $this->cashier, $this->branch);

    $client->postJson("/api/billing/invoices/{$billing->id}/items/cancel", [
        'item_ids' => [$billing->items()->value('id')],
        'reason' => 'Patient left',
    ])->assertConflict()->assertJsonPath('code', 'HEALTH_PACKAGE_BILL_LOCKED');
    $client->postJson("/api/billing/invoices/{$billing->id}/items/quote", [
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
    ])->assertConflict()->assertJsonPath('code', 'HEALTH_PACKAGE_BILL_LOCKED');
    $client->postJson("/api/billing/invoices/{$billing->id}/discount/quote", ['amount' => 10_000])
        ->assertConflict()->assertJsonPath('code', 'HEALTH_PACKAGE_BILL_LOCKED');
});

it('keeps Health Package off the general bill form', function () {
    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices/quote', [
        'items' => [['test_item_id' => $this->xray->id]],
        'patient_type' => 'health_package',
    ])->assertJsonValidationErrors('patient_type');

    $types = signInToBranch($this, $this->cashier, $this->branch)->getJson('/api/billing/patient-types')->assertOk()->json('data');

    expect(array_column($types, 'value'))->toContain('general')->not->toContain('health_package');
});

it('offers the active packages for the patient\'s gender and the configured default doctor', function () {
    executiveCheckup($this);
    executiveCheckup($this, ['name' => 'Well Woman', 'gender' => HealthPackageGender::Female]);
    executiveCheckup($this, ['name' => 'Retired', 'is_active' => false]);
    config(['billing.health_package.default_doctor_code' => $this->doctor->code]);
    $client = signInToBranch($this, $this->cashier, $this->branch);

    expect(array_column($client->getJson('/api/billing/health-package-invoices/packages?gender=male')->assertOk()->json('data'), 'name'))
        ->toBe(['Executive Checkup'])
        ->and(array_column($client->getJson('/api/billing/health-package-invoices/packages')->json('data'), 'name'))
        ->toBe(['Executive Checkup', 'Well Woman']);
    $client->getJson('/api/billing/health-package-invoices/defaults')->assertOk()->assertJsonPath('data.doctor.id', $this->doctor->id);
});
