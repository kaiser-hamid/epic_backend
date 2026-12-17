<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->marketer = User::factory()->create();
    grantInBranch($this->marketer, $this->branch, SharedPermission::DiscountPolicyView, SharedPermission::DiscountPolicyManage, SharedPermission::BillingCreate);
});

/**
 * Every discount group at the given percents, the others not discounted.
 *
 * @param  array<string, int|float>  $percents
 * @return array<string, int|float|null>
 */
function policyRates(array $percents = []): array
{
    $rates = array_fill_keys(array_map(fn (DiscountGroup $group): string => $group->value, DiscountGroup::cases()), null);

    return [...$rates, ...$percents];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function editPolicy(mixed $test, DiscountPolicy $policy, array $overrides = []): TestResponse
{
    return signInToBranch($test, $test->marketer, $test->branch)->putJson("/api/billing/discount-policies/{$policy->id}", [
        'rates' => policyRates(),
        'is_active' => true,
        ...$overrides,
    ]);
}

it('edits a policy\'s rates and status only, audits the change and offers the new rates on the next bill', function () {
    $policy = DiscountPolicy::factory()->ofType(PatientType::Staff)->percents(['pathology_regular' => 65, 'imaging' => 35])
        ->withReference(DiscountReferenceType::Staff)->needsApproval(DiscountApproval::Staff)
        ->create(['code' => 'EMPLOYEE_FAMILY', 'name' => 'EHCL Employee & Family']);
    $staffRates = fn (): array => collect(signInToBranch($this, $this->marketer, $this->branch)->getJson('/api/billing/patient-types')->json('data'))
        ->firstWhere('value', 'staff')['discount_policies'][0]['rates'];
    expect($staffRates()[0]['discount_percent'])->toBe(65);

    editPolicy($this, $policy, [
        'name' => 'Renamed',
        'reference_type' => null,
        'approval' => null,
        'rates' => policyRates(['pathology_regular' => 70, 'imaging' => 12.5]),
    ])->assertOk()
        ->assertJsonPath('data.name', 'EHCL Employee & Family')
        ->assertJsonPath('data.patient_type', ['value' => 'staff', 'label' => 'Staff/Family/Relatives'])
        ->assertJsonPath('data.rates.0.discount_percent', 70)
        ->assertJsonPath('data.rates.2.discount_percent', 12.5);

    $policy->refresh();
    $audit = AuditLog::where('action', AuditAction::DiscountPolicyUpdated)->sole();
    expect($policy->pathology_regular_bp)->toBe(7000)
        ->and($policy->imaging_bp)->toBe(1250)
        ->and($policy->reference_type)->toBe(DiscountReferenceType::Staff)
        ->and($policy->approval)->toBe(DiscountApproval::Staff)
        ->and($audit->old_values)->toBe(['pathology_regular_bp' => 6500, 'imaging_bp' => 3500])
        ->and($audit->new_values)->toBe(['pathology_regular_bp' => 7000, 'imaging_bp' => 1250])
        ->and($staffRates()[0]['discount_percent'])->toBe(70);
});

it('refuses rates on a custom policy and rates out of range or finer than a hundredth', function () {
    $custom = DiscountPolicy::factory()->custom()->create();

    editPolicy($this, $custom, ['rates' => policyRates(['imaging' => 10])])
        ->assertUnprocessable()->assertJson(['code' => 'VALIDATION_FAILED'])->assertJsonValidationErrors(['rates']);
    editPolicy($this, $custom, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

    editPolicy($this, DiscountPolicy::factory()->create(), ['rates' => policyRates(['imaging' => 100.5, 'daycare' => 10.125])])
        ->assertUnprocessable()->assertJsonValidationErrors(['rates.imaging', 'rates.daycare']);
});

it('keeps General Patient active', function () {
    $general = DiscountPolicy::factory()->percent(25)->create(['code' => DiscountPolicy::GENERAL]);

    editPolicy($this, $general, ['is_active' => false])->assertUnprocessable()->assertJsonValidationErrors(['is_active']);
    editPolicy($this, $general, ['rates' => policyRates(['pathology_regular' => 20])])
        ->assertOk()->assertJsonPath('data.is_default', true);
});

it('lets a viewer list the policies but not edit them', function () {
    $viewer = User::factory()->create();
    grantInBranch($viewer, $this->branch, SharedPermission::DiscountPolicyView);
    $policy = DiscountPolicy::factory()->create();

    signInToBranch($this, $viewer, $this->branch)->getJson('/api/billing/discount-policies')
        ->assertOk()->assertJsonPath('data.0.id', $policy->id)->assertJsonPath('meta.row_count', 1);
    signInToBranch($this, $viewer, $this->branch)->putJson("/api/billing/discount-policies/{$policy->id}", [])->assertForbidden();
});
