<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\DirectorShareholderKind;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\Vendor;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->marketer = User::factory()->create();
});

/**
 * Sends a request to Config > Marketing as the marketer, granted view and manage unless the test grants otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function marketing(mixed $test, string $method, string $path, array $payload = []): TestResponse
{
    if (! $test->marketer->branchPermissions()->exists()) {
        grantInBranch($test->marketer, $test->branch, SharedPermission::DiscountReferenceView, SharedPermission::DiscountReferenceManage);
    }

    return signInToBranch($test, $test->marketer, $test->branch)->json($method, "/api/marketing/{$path}", $payload);
}

it('adds an entry with the list\'s next code and audits it', function () {
    marketing($this, 'POST', 'corporates', [
        'name' => 'Sample Steels Ltd.', 'address' => 'Agrabad, Chattogram', 'phone' => '031-711000', 'scope' => 'both', 'is_active' => true,
    ])->assertCreated()->assertJsonPath('data', [
        'id' => Corporate::sole()->id,
        'code' => 'COR0001',
        'name' => 'Sample Steels Ltd.',
        'kind' => null,
        'scope' => ['value' => 'both', 'label' => 'Both'],
        'address' => 'Agrabad, Chattogram',
        'phone' => '031-711000',
        'is_active' => true,
        'is_used' => false,
        'created_at' => Corporate::sole()->created_at->toIso8601String(),
        'updated_at' => Corporate::sole()->updated_at->toIso8601String(),
    ]);

    expect(AuditLog::where('action', AuditAction::DiscountReferenceCreated)->sole()->new_values)
        ->toMatchArray(['code' => 'COR0001', 'name' => 'Sample Steels Ltd.', 'scope' => 'both', 'is_active' => true]);
});

it('requires the name and status, and refuses a malformed phone', function () {
    marketing($this, 'POST', 'vendors', [])
        ->assertUnprocessable()
        ->assertJson(['code' => 'VALIDATION_FAILED'])
        ->assertJsonValidationErrors(['name', 'is_active']);

    marketing($this, 'POST', 'vendors', ['name' => 'Medi Supplies', 'is_active' => true, 'phone' => 'call us'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);

    expect(Vendor::count())->toBe(0);
});

it('numbers each list on its own with a three-letter prefix, skipping codes already taken, deleted ones included', function () {
    Vendor::factory()->create(['code' => 'VEN0001']);
    Vendor::factory()->create(['code' => 'VEN0002'])->delete();
    $payload = ['name' => 'Medi Supplies', 'is_active' => true];

    marketing($this, 'POST', 'vendors', $payload)->assertCreated()->assertJsonPath('data.code', 'VEN0003');
    marketing($this, 'POST', 'vendors', $payload)->assertJsonPath('data.code', 'VEN0004');
    marketing($this, 'POST', 'sister-concerns', $payload)->assertJsonPath('data.code', 'SCN0001');
    marketing($this, 'POST', 'special-doctor-wards', [...$payload, 'kind' => 'ward'])->assertJsonPath('data.code', 'SDW0001');
});

it('requires a kind on the lists with kinds and refuses one on the others', function () {
    $payload = ['name' => 'Sample Director', 'is_active' => true];

    marketing($this, 'POST', 'director-shareholders', $payload)
        ->assertJsonValidationErrors(['kind' => 'The kind must be one of: director, shareholder.']);
    marketing($this, 'POST', 'director-shareholders', [...$payload, 'kind' => 'ward'])->assertJsonValidationErrors('kind');
    marketing($this, 'POST', 'labs', [...$payload, 'kind' => 'director'])
        ->assertJsonValidationErrors(['kind' => 'Labs have no kind.']);

    marketing($this, 'POST', 'director-shareholders', [...$payload, 'kind' => 'director'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'DSH0001')
        ->assertJsonPath('data.kind', ['value' => 'director', 'label' => 'Director']);
    expect(DirectorShareholder::sole()->kind)->toBe(DirectorShareholderKind::Director);
});

it('edits and deactivates an entry, keeping its code and auditing only what changed', function () {
    $lab = Lab::factory()->create(['code' => 'LAB0001', 'name' => 'Old Name']);

    marketing($this, 'PUT', "labs/{$lab->id}", ['code' => 'LAB9999', 'name' => 'Chattogram Diagnostic Lab', 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.code', 'LAB0001')
        ->assertJsonPath('data.name', 'Chattogram Diagnostic Lab')
        ->assertJsonPath('data.is_active', false);

    $audit = AuditLog::where('action', AuditAction::DiscountReferenceUpdated)->sole();
    expect($lab->refresh()->is_active)->toBeFalse()
        ->and($audit->old_values)->toBe(['name' => 'Old Name', 'is_active' => true])
        ->and($audit->new_values)->toBe(['name' => 'Chattogram Diagnostic Lab', 'is_active' => false]);
});

it('lists one list filtered by search, status and kind, saying which entries are on a bill', function () {
    $director = DirectorShareholder::factory()->director()->create(['code' => 'DSH0001', 'name' => 'Abdul Karim']);
    DirectorShareholder::factory()->create(['code' => 'DSH0002', 'name' => 'Abdul Halim']);
    DirectorShareholder::factory()->inactive()->create(['code' => 'DSH0003', 'name' => 'Abdul Malek']);
    Lab::factory()->create(['name' => 'Abdul Lab']);
    Billing::factory()->create(['discount_reference_type' => 'sh.director_shareholder', 'discount_reference_id' => $director->id]);
    $codes = fn (string $query) => marketing($this, 'GET', "director-shareholders?{$query}")->assertOk()->json('data.*.code');

    expect($codes('filter[search]=abdul'))->toBe(['DSH0002', 'DSH0001', 'DSH0003'])
        ->and($codes('filter[is_active]=true&sort=code'))->toBe(['DSH0001', 'DSH0002'])
        ->and($codes('filter[kind]=director'))->toBe(['DSH0001'])
        ->and(marketing($this, 'GET', 'director-shareholders?sort=code')->json('data.*.is_used'))->toBe([true, false, false]);
});

it('deletes an entry no bill names, and refuses with 409 one that is on a bill', function () {
    $unused = Vendor::factory()->create();
    $used = Vendor::factory()->create();
    Billing::factory()->create(['discount_reference_type' => 'sh.vendor', 'discount_reference_id' => $used->id]);

    marketing($this, 'DELETE', "vendors/{$used->id}")->assertConflict()->assertJson(['code' => 'DISCOUNT_REFERENCE_IN_USE']);
    marketing($this, 'DELETE', "vendors/{$unused->id}")->assertNoContent();

    expect(Vendor::pluck('id')->all())->toBe([$used->id])
        ->and(Vendor::withTrashed()->count())->toBe(2)
        ->and(AuditLog::where('action', AuditAction::DiscountReferenceDeleted)->count())->toBe(1);
    marketing($this, 'GET', "vendors/{$unused->id}")->assertNotFound();
});

it('returns 404 for an unknown list, staff accounts, or an entry of another list', function () {
    $lab = Lab::factory()->create();

    marketing($this, 'GET', 'hospitals')->assertNotFound();
    marketing($this, 'GET', 'staff')->assertNotFound();
    marketing($this, 'GET', "labs/{$lab->id}")->assertOk();
    marketing($this, 'GET', 'vendors/'.($lab->id + 1000))->assertNotFound();
});

it('lets a viewer list the entries but forbids changes with 403', function () {
    grantInBranch($this->marketer, $this->branch, SharedPermission::DiscountReferenceView);

    marketing($this, 'GET', 'corporates')->assertOk();
    marketing($this, 'POST', 'corporates', ['name' => 'Sample Steels Ltd.', 'is_active' => true])->assertForbidden();

    expect(Corporate::count())->toBe(0);
});
