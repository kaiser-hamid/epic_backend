<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Doctor\Models\DoctorDepartment;
use Modules\Shared\Rbac\Enums\SharedPermission;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->staff = User::factory()->create();
    $this->medicine = DoctorDepartment::factory()->create(['numbering_code' => 'MD']);
});

function addDoctor(mixed $test, array $overrides = []): TestResponse
{
    return signInToBranch($test, $test->staff, $test->branch)->postJson('/api/doctors', [
        'department_id' => $test->medicine->id,
        'name' => 'Dr. Rahim Uddin',
        'degree' => 'MBBS, FCPS (Medicine)',
        ...$overrides,
    ]);
}

it('codes doctors D + the department numbering code + a five-digit counter of that department', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::DoctorCreate);
    $surgery = DoctorDepartment::factory()->create(['numbering_code' => 'SG']);

    addDoctor($this)->assertCreated()->assertJsonPath('data.code', 'DMD00001');
    addDoctor($this)->assertCreated()->assertJsonPath('data.code', 'DMD00002');
    addDoctor($this, ['department_id' => $surgery->id])->assertCreated()->assertJsonPath('data.code', 'DSG00001');

    $doctor = Doctor::where('code', 'DSG00001')->sole();
    expect($doctor->is_active)->toBeTrue()
        ->and($doctor->created_by)->toBe($this->staff->id)
        ->and(AuditLog::where('action', AuditAction::DoctorCreated)->count())->toBe(3);
});

it('skips a code that is already taken', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::DoctorCreate);
    Doctor::factory()->create(['code' => 'DMD00001', 'department_id' => $this->medicine->id]);

    addDoctor($this)->assertCreated()->assertJsonPath('data.code', 'DMD00002');
});

it('lets doctor administrators and billing staff add a doctor', function (SharedPermission $permission) {
    grantInBranch($this->staff, $this->branch, $permission);

    addDoctor($this)->assertCreated();
})->with([SharedPermission::DoctorCreate, SharedPermission::BillingCreate]);

it('refuses staff who neither add doctors nor bill', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::BillingView);

    addDoctor($this)->assertForbidden();

    expect(Doctor::count())->toBe(0);
});

it('requires the department, name and degree', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::DoctorCreate);

    signInToBranch($this, $this->staff, $this->branch)
        ->postJson('/api/doctors', ['address' => 'Chawkbazar'])
        ->assertUnprocessable()
        ->assertJson(['code' => 'VALIDATION_FAILED'])
        ->assertJsonValidationErrors(['department_id', 'name', 'degree']);
});

it('rejects a phone number that is not a Bangladeshi mobile number', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::DoctorCreate);

    addDoctor($this, ['phone' => '0171234567'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});

it('rejects an inactive department', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::DoctorCreate);
    $closed = DoctorDepartment::factory()->inactive()->create();

    addDoctor($this, ['department_id' => $closed->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['department_id']);

    expect(Doctor::count())->toBe(0);
});

it('offers only active departments to pick from, by title', function () {
    DoctorDepartment::factory()->create(['title' => 'Cardiology']);
    DoctorDepartment::factory()->inactive()->create(['title' => 'Anaesthesia']);
    $this->medicine->update(['title' => 'Medicine']);

    $response = signInToBranch($this, $this->staff, $this->branch)
        ->getJson('/api/doctor-departments')
        ->assertOk();

    expect($response->json('data.*.title'))->toBe(['Cardiology', 'Medicine']);
});
