<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingReferralChange);

    $this->karim = Doctor::factory()->create(['code' => 'DMD00001', 'name' => 'Dr. A. Karim']);
    $this->billing = Billing::factory()->create(['branch_id' => $this->branch->id]);
    $this->referral = BillingReferral::factory()->create([
        'billing_id' => $this->billing->id, 'doctor_id' => $this->karim->id, 'second_doctor_id' => null,
        'is_self_referral' => false,
    ]);
});

/**
 * @param  array<string, mixed>  $payload
 */
function changeReferral(TestCase $test, array $payload, ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->cashier, $test->branch)
        ->putJson("/api/billing/invoices/{$test->billing->id}/referral", ['reason' => 'Wrong doctor picked', ...$payload]);
}

it('changes the referring and second doctor, with one history row', function () {
    $rahman = Doctor::factory()->create(['code' => 'DMD00002', 'name' => 'Dr. M. Rahman']);
    $second = Doctor::factory()->create();

    changeReferral($this, ['doctor_id' => $rahman->id, 'is_self_referral' => false, 'second_doctor_id' => $second->id])
        ->assertOk()
        ->assertJsonPath('data.referral.doctor.name', 'Dr. M. Rahman')
        ->assertJsonPath('data.referral.second_doctor.id', $second->id)
        ->assertJsonPath('data.changes.0.kind', InvoiceChangeKind::ReferralChanged->value)
        ->assertJsonPath('data.changes.0.reason', 'Wrong doctor picked')
        ->assertJsonPath('data.changes.0.details.old.doctor.code', 'DMD00001')
        ->assertJsonPath('data.changes.0.details.new.doctor.code', 'DMD00002');

    // Sending the same referral again changes nothing and writes no history.
    changeReferral($this, ['doctor_id' => $rahman->id, 'is_self_referral' => false, 'second_doctor_id' => $second->id])->assertOk();

    expect(BillingChange::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'billing.invoice_referral_changed')->count())->toBe(1);
});

it('applies the bill form\'s self-referral rules', function () {
    changeReferral($this, ['doctor_id' => $this->karim->id, 'is_self_referral' => true, 'second_doctor_id' => null])
        ->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    changeReferral($this, ['doctor_id' => null, 'is_self_referral' => true, 'second_doctor_id' => Doctor::factory()->create()->id])
        ->assertUnprocessable()->assertJsonValidationErrors('second_doctor_id');
    changeReferral($this, ['doctor_id' => null, 'is_self_referral' => false, 'second_doctor_id' => null])
        ->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    changeReferral($this, ['doctor_id' => $this->karim->id, 'is_self_referral' => false, 'second_doctor_id' => $this->karim->id])
        ->assertUnprocessable()->assertJsonValidationErrors('second_doctor_id');
    changeReferral($this, ['doctor_id' => $this->karim->id, 'is_self_referral' => false, 'second_doctor_id' => null, 'reason' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    changeReferral($this, ['doctor_id' => null, 'is_self_referral' => true, 'second_doctor_id' => null])
        ->assertOk()->assertJsonPath('data.referral.is_self_referral', true)->assertJsonPath('data.referral.doctor', null);
});

it('keeps the bill\'s own doctor after it is deactivated, but takes no other inactive doctor', function () {
    $this->karim->update(['is_active' => false]);
    $retired = Doctor::factory()->create(['is_active' => false]);
    $second = Doctor::factory()->create();

    changeReferral($this, ['doctor_id' => $retired->id, 'is_self_referral' => false, 'second_doctor_id' => null])
        ->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    changeReferral($this, ['doctor_id' => $this->karim->id, 'is_self_referral' => false, 'second_doctor_id' => $second->id])
        ->assertOk()->assertJsonPath('data.referral.second_doctor.id', $second->id);
});

it('refuses a cancelled bill, and staff without the permission in the bill\'s branch', function () {
    $other = User::factory()->create();
    grantInBranch($other, $this->branch, SharedPermission::BillingView, SharedPermission::BillingUpdate);
    $payload = ['doctor_id' => null, 'is_self_referral' => true, 'second_doctor_id' => null];

    changeReferral($this, $payload, $other)->assertForbidden();

    $this->billing->update(['status' => BillingStatus::Cancelled]);
    changeReferral($this, $payload)->assertConflict()->assertJsonPath('code', 'INVOICE_CANCELLED');
    expect($this->referral->refresh()->is_self_referral)->toBeFalse();
});
