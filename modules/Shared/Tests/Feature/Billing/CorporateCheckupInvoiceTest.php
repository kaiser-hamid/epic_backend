<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate, SharedPermission::BillingCancel, SharedPermission::BillingDueCollect,
        SharedPermission::BillingItemAdd, SharedPermission::BillingItemCancel, SharedPermission::BillingDiscountChange);

    $needle = TestItem::factory()->consumable(ConsumableType::Needle)->create(['rate' => 2_000]);
    $edta = TestItem::factory()->consumable(ConsumableType::Tube)->create(['rate' => 3_000]);
    $this->cbc = TestItem::factory()->collection([$edta, $needle])->create(['rate' => 50_000]);
    $this->xray = TestItem::factory()->create(['rate' => 70_000]);

    $this->company = Corporate::factory()->checkup()->create(['name' => 'X Corporation', 'address' => 'Motijheel, Dhaka']);
    // Exams 1,200 tk + needle and tube 50 tk = 1,250 tk today, billed to the company at 1,000 tk.
    $this->group = CorporateCheckupGroup::factory()->withItems([$this->cbc, $this->xray, $needle, $edta])
        ->create(['corporate_id' => $this->company->id, 'name' => 'Group A', 'package_price' => 100_000, 'delivery_hours' => 48]);
    $this->employee = CorporateEmployee::factory()->create([
        'corporate_checkup_group_id' => $this->group->id,
        'employee_code' => 'E-1023',
        'name' => 'Rahim Uddin',
        'phone' => '01711000000',
        'date_of_birth' => '1986-01-15',
        'age_years' => 40,
    ]);
});

/**
 * Saves a Corp. Pre-health Entry bill for the employee as the cashier: self referral, no photo.
 *
 * @param  array<string, mixed>  $payload
 */
function billCheckup(TestCase $test, ?CorporateEmployee $employee = null, array $payload = []): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/corporate-checkup-invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'corporate_employee_id' => ($employee ?? $test->employee)->id,
        'referral' => ['is_self_referral' => true],
        ...$payload,
    ]);
}

it('bills the employee\'s group at its price, all due, the patient taken from the employee and the company\'s address', function () {
    $this->travelTo(now()->setDate(2026, 12, 17)->setTime(10, 0));

    billCheckup($this, payload: ['paid_amount' => 100_000])->assertCreated()
        ->assertJsonPath('data.patient_type.value', 'corporate_checkup')
        ->assertJsonPath('data.corporate_checkup.corporate_name', 'X Corporation')
        ->assertJsonPath('data.subtotal_amount', 125_000)
        ->assertJsonPath('data.discount_amount', 25_000)
        ->assertJsonPath('data.amount', 100_000)
        ->assertJsonPath('data.paid_amount', 0)
        ->assertJsonPath('data.due_amount', 100_000)
        ->assertJsonPath('data.delivery_at', now()->addHours(48)->toIso8601String());

    $patient = PatientMaster::sole();

    expect($patient->only(['name', 'phone', 'address']))->toBe(['name' => 'Rahim Uddin', 'phone' => '01711000000', 'address' => 'Motijheel, Dhaka'])
        ->and($patient->date_of_birth->toDateString())->toBe('1986-01-15')
        ->and($this->employee->refresh()->patient_id)->toBe($patient->id);
});

it('gives each employee one checkup, a cancelled bill freeing them for another with the same patient', function () {
    $first = billCheckup($this)->assertCreated()->json('data');

    billCheckup($this)->assertConflict()
        ->assertJsonPath('code', 'CORPORATE_CHECKUP_ALREADY_TAKEN')
        ->assertJsonPath('message', "This employee has already had their checkup (bill {$first['invoice_no']}).");

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$first['id']}/cancel", ['reason' => 'Billed in error'])->assertOk();

    billCheckup($this)->assertCreated();

    expect(Billing::count())->toBe(2)->and(PatientMaster::count())->toBe(1);
});

it('locks a checkup bill against Exam Cancel, Post Exam Add, Post Order Discount and Due Collection', function () {
    $billing = Billing::findOrFail(billCheckup($this)->assertCreated()->json('data.id'));
    $client = signInToBranch($this, $this->cashier, $this->branch);

    $client->postJson("/api/billing/invoices/{$billing->id}/items/cancel", [
        'item_ids' => [$billing->items()->value('id')],
        'reason' => 'Patient left',
    ])->assertConflict()->assertJsonPath('code', 'CORPORATE_CHECKUP_BILL_LOCKED');
    $client->postJson("/api/billing/invoices/{$billing->id}/items/quote", [
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
    ])->assertConflict()->assertJsonPath('code', 'CORPORATE_CHECKUP_BILL_LOCKED');
    $client->postJson("/api/billing/invoices/{$billing->id}/discount/quote", ['amount' => 10_000])
        ->assertConflict()->assertJsonPath('code', 'CORPORATE_CHECKUP_BILL_LOCKED');
    $client->postJson("/api/billing/invoices/{$billing->id}/payments", ['idempotency_key' => (string) Str::uuid(), 'amount' => 10_000])
        ->assertConflict()->assertJsonPath('code', 'CORPORATE_CHECKUP_DUE_LOCKED');
});

it('refuses an employee who can\'t be billed today', function (Closure $breakIt) {
    $breakIt($this);

    billCheckup($this)->assertUnprocessable()->assertJsonPath('code', 'CORPORATE_CHECKUP_NOT_BILLABLE');
    expect(Billing::count())->toBe(0);
})->with([
    'employee inactive' => [fn (TestCase $test) => $test->employee->update(['is_active' => false])],
    'company inactive' => [fn (TestCase $test) => $test->company->update(['is_active' => false])],
    'group inactive' => [fn (TestCase $test) => $test->group->update(['is_active' => false])],
    'an exam deactivated' => [fn (TestCase $test) => $test->xray->update(['is_active' => false])],
]);

it('takes no marketing staff reference', function () {
    billCheckup($this, payload: ['referral' => ['is_self_referral' => true, 'referred_by_staff_id' => $this->cashier->id]])
        ->assertJsonValidationErrors(['referral.referred_by_staff_id' => 'A corporate checkup bill takes no marketing staff reference.']);
});

it('finds the company\'s employees by name, showing those already checked up with their bill', function () {
    CorporateEmployee::factory()->create(['corporate_checkup_group_id' => $this->group->id, 'name' => 'Rahima Khatun']);
    CorporateEmployee::factory()->create(['name' => 'Rahim Other Company']);
    $invoiceNo = billCheckup($this)->assertCreated()->json('data.invoice_no');

    $found = signInToBranch($this, $this->cashier, $this->branch)
        ->getJson("/api/billing/corporate-checkup-invoices/employees?corporate_id={$this->company->id}&search=rahim")
        ->assertOk()->json('data');

    expect(array_column($found, 'name'))->toBe(['Rahim Uddin', 'Rahima Khatun'])
        ->and($found[0]['checkup']['invoice_no'])->toBe($invoiceNo)
        ->and($found[1]['checkup'])->toBeNull();
});
