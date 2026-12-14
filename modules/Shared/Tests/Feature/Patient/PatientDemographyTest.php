<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Tests\TestCase;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 14));
    $this->branch = Branch::factory()->create();
    $this->inCharge = User::factory()->create();
    grantInBranch($this->inCharge, $this->branch, SharedPermission::PatientView, SharedPermission::PatientUpdate);

    $this->patient = PatientMaster::factory()->create([
        'patient_no' => 'PT-000123', 'title' => 'mr', 'name' => 'Abdul Karim', 'address' => 'Mirpur 10, Dhaka',
        'age_years' => 40, 'age_months' => 0, 'age_days' => 0, 'date_of_birth' => '1986-12-14',
        'gender' => 'male', 'marital_status' => 'married', 'blood_group' => 'A_POS',
        'phone' => '01711000000', 'national_id' => null,
    ]);
});

/**
 * The patient's whole record as the edit form sends it, with `$changes` applied.
 *
 * @param  array<string, mixed>  $changes
 */
function updatePatient(TestCase $test, array $changes, ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->inCharge, $test->branch)->putJson("/api/patients/{$test->patient->id}", [
        'title' => 'mr', 'name' => 'Abdul Karim', 'address' => 'Mirpur 10, Dhaka',
        'age_years' => 40, 'age_months' => 0, 'age_days' => 0, 'date_of_birth' => '1986-12-14',
        'gender' => 'male', 'marital_status' => 'married', 'blood_group' => 'A_POS',
        'phone' => '01711000000', 'national_id' => null,
        ...$changes,
    ]);
}

it('corrects the details, keeps the patient no, and audits only what changed', function () {
    updatePatient($this, ['name' => ' Abdul Karim Khan ', 'phone' => '01811000000', 'patient_no' => 'PT-999999'])
        ->assertOk()
        ->assertJsonPath('data.patient_no', 'PT-000123')
        ->assertJsonPath('data.name', 'Abdul Karim Khan')
        ->assertJsonPath('data.phone', '01811000000');

    $audit = AuditLog::query()->where('action', 'patient.updated')->sole();
    expect($audit->old_values)->toBe(['name' => 'Abdul Karim', 'phone' => '01711000000'])
        ->and($audit->new_values)->toBe(['name' => 'Abdul Karim Khan', 'phone' => '01811000000']);

    // The same record again changes nothing and writes no audit entry.
    updatePatient($this, ['name' => 'Abdul Karim Khan', 'phone' => '01811000000'])->assertOk();
    expect(AuditLog::query()->where('action', 'patient.updated')->count())->toBe(1);
});

it('keeps age and date of birth consistent: the date of birth wins, else it follows the age', function () {
    updatePatient($this, ['date_of_birth' => '2026-07-04', 'age_years' => 40])
        ->assertOk()
        ->assertJsonPath('data.age_label', '5M')
        ->assertJsonPath('data.date_of_birth', '2026-07-04');

    updatePatient($this, ['date_of_birth' => null, 'age_years' => 30, 'age_months' => null, 'age_days' => null])
        ->assertOk()
        ->assertJsonPath('data.age_years', 30)
        ->assertJsonPath('data.date_of_birth', '1996-12-14');

    updatePatient($this, ['date_of_birth' => null, 'age_years' => null])
        ->assertUnprocessable()->assertJsonValidationErrors('age_years');
});

it('lists patients by exact patient no, or by name, phone or address', function () {
    PatientMaster::factory()->create(['name' => 'Rina Begum', 'address' => 'Uttara, Dhaka', 'phone' => '01922000000']);
    $list = fn (string $query) => signInToBranch($this, $this->inCharge, $this->branch)->getJson("/api/patients?{$query}");

    $list('filter[patient_no]=PT-000123')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Abdul Karim');
    $list('filter[patient_no]=PT-00012')->assertOk()->assertJsonCount(0, 'data');
    $list('filter[search]=Uttara')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Rina Begum');
    $list('filter[search]=0171100')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Abdul Karim');
});

it('needs the patient update permission', function () {
    $cashier = User::factory()->create();
    grantInBranch($cashier, $this->branch, SharedPermission::PatientView, SharedPermission::PatientCreate);

    updatePatient($this, ['name' => 'Someone Else'], $cashier)->assertForbidden();
    expect($this->patient->refresh()->name)->toBe('Abdul Karim');
});
