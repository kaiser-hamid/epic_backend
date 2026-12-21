<?php

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::TestItemView, SharedPermission::TestItemCreate, SharedPermission::TestItemUpdate);
});

it('codes a new sample type S0001 onwards and keeps its code and name unique', function () {
    $add = fn (string $name) => signInToBranch($this, $this->catalogAdmin, $this->branch)
        ->postJson('/api/catalog/sample-types', ['name' => $name, 'is_active' => true]);

    expect([$add('Blood')->assertCreated()->json('data.code'), $add('Urine')->assertCreated()->json('data.code')])->toBe(['S0001', 'S0002']);

    $add('urine')->assertJsonValidationErrors(['name' => 'This name is already taken.']);

    $sputum = $add('Sputum')->json('data');
    signInToBranch($this, $this->catalogAdmin, $this->branch)
        ->putJson("/api/catalog/sample-types/{$sputum['id']}", ['name' => 'Sputum (Early Morning)', 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.code', 'S0003')
        ->assertJsonPath('data.is_active', false);
});

it('offers only active masters to an exam\'s Additional Settings', function () {
    $view = signInToBranch($this, $this->catalogAdmin, $this->branch);
    $view->postJson('/api/catalog/report-groups', ['name' => 'Biochemistry', 'report_header' => 'BIOCHEMISTRY REPORT', 'is_active' => true])->assertCreated();
    $view->postJson('/api/catalog/report-groups', ['name' => 'Retired', 'is_active' => false])->assertCreated();

    $view->getJson('/api/catalog/test-items/report-group-options')->assertOk()->assertJsonPath('data.*.name', ['Biochemistry']);
});
