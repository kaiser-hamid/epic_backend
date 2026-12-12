<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->inCharge = User::factory()->create(['name' => 'Nasima Akter']);
    grantInBranch($this->inCharge, $this->branch, SharedPermission::BillingView, SharedPermission::BillingUpdate);

    $this->billing = Billing::factory()->create(['branch_id' => $this->branch->id, 'remarks' => 'Fasting']);
    BillingReferral::factory()->create(['billing_id' => $this->billing->id]);
    $this->cbc = BillingItem::factory()->create([
        'billing_id' => $this->billing->id, 'test_item_id' => TestItem::factory()->create(['name' => 'CBC'])->id,
    ]);
    $this->esr = BillingItem::factory()->create([
        'billing_id' => $this->billing->id, 'test_item_id' => TestItem::factory()->create(['name' => 'ESR'])->id,
    ]);
});

function orderUpdate(TestCase $test, Billing $billing, array $payload, ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->inCharge, $test->branch)
        ->patchJson("/api/billing/invoices/{$billing->id}", $payload);
}

it('finds the session branch\'s bill by its invoice no, and no other branch\'s', function () {
    $otherBranchBill = Billing::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $find = fn (string $invoiceNo) => signInToBranch($this, $this->inCharge, $this->branch)
        ->getJson('/api/billing/invoices/find?invoice_no='.urlencode($invoiceNo));

    $find(" {$this->billing->invoice_no} ")
        ->assertOk()
        ->assertJsonPath('data.id', $this->billing->id)
        ->assertJsonPath('data.items.0.name', 'CBC')
        ->assertJsonPath('data.changes', []);

    $find($otherBranchBill->invoice_no)->assertNotFound()->assertJsonPath('code', 'INVOICE_NOT_FOUND');
    $find('NOPE0001')->assertNotFound()->assertJsonPath('code', 'INVOICE_NOT_FOUND');
});

it('updates the remarks, the marketing staff reference and a proxy exam name, keeping the catalog name', function () {
    $staff = User::factory()->create(['name' => 'Rafiq Uddin']);

    orderUpdate($this, $this->billing, [
        'remarks' => 'Report by email',
        'referred_by_staff_id' => $staff->id,
        'items' => [['id' => $this->cbc->id, 'proxy_name' => '  Complete Blood Count  ']],
        'reason' => 'Doctor asked for the full name',
    ])
        ->assertOk()
        ->assertJsonPath('data.remarks', 'Report by email')
        ->assertJsonPath('data.referral.referred_by_staff.name', 'Rafiq Uddin')
        ->assertJsonPath('data.items.0.name', 'Complete Blood Count')
        ->assertJsonPath('data.items.0.catalog_name', 'CBC')
        ->assertJsonPath('data.items.0.proxy_name', 'Complete Blood Count')
        ->assertJsonPath('data.items.1.name', 'ESR')
        ->assertJsonPath('data.changes.0.label', 'Order updated')
        ->assertJsonPath('data.changes.0.created_by.name', 'Nasima Akter');

    $old = [
        'remarks' => 'Fasting',
        'referred_by_staff_id' => null,
        'items' => [['id' => $this->cbc->id, 'catalog_name' => 'CBC', 'proxy_name' => null]],
    ];
    $new = [
        'remarks' => 'Report by email',
        'referred_by_staff_id' => $staff->id,
        'items' => [['id' => $this->cbc->id, 'catalog_name' => 'CBC', 'proxy_name' => 'Complete Blood Count']],
    ];
    expect($this->cbc->testItem->refresh()->name)->toBe('CBC')
        ->and(BillingChange::query()->sole())
        ->kind->toBe(InvoiceChangeKind::OrderUpdated)
        ->reason->toBe('Doctor asked for the full name')
        ->created_by->toBe($this->inCharge->id)
        ->details->toBe(['old' => $old, 'new' => $new])
        ->and(AuditLog::query()->where('action', 'billing.invoice_updated')->sole())
        ->actor_id->toBe($this->inCharge->id)
        ->old_values->toBe($old)
        ->new_values->toBe($new);
});

it('clears a proxy name sent blank or as the catalog name itself', function () {
    $this->cbc->update(['proxy_name' => 'Complete Blood Count']);
    $this->esr->update(['proxy_name' => 'Erythrocyte Sedimentation Rate']);

    orderUpdate($this, $this->billing, ['items' => [
        ['id' => $this->cbc->id, 'proxy_name' => '   '],
        ['id' => $this->esr->id, 'proxy_name' => 'ESR'],
    ]])
        ->assertOk()
        ->assertJsonPath('data.items.0.name', 'CBC')
        ->assertJsonPath('data.items.1.name', 'ESR');

    expect($this->cbc->refresh()->proxy_name)->toBeNull()
        ->and($this->esr->refresh()->proxy_name)->toBeNull();
});

it('writes no history or audit entry when nothing changes', function () {
    orderUpdate($this, $this->billing, [
        'remarks' => 'Fasting',
        'items' => [['id' => $this->cbc->id, 'proxy_name' => 'CBC']],
    ])->assertOk()->assertJsonPath('data.changes', []);

    expect(BillingChange::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'billing.invoice_updated')->count())->toBe(0);
});

it('refuses a cancelled bill and a line of another bill, saving nothing', function () {
    $otherLine = BillingItem::factory()->create();

    orderUpdate($this, $this->billing, ['items' => [['id' => $otherLine->id, 'proxy_name' => 'Renamed']]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.id');

    $this->billing->update(['status' => BillingStatus::Cancelled]);

    orderUpdate($this, $this->billing, ['remarks' => 'Too late'])
        ->assertConflict()
        ->assertJsonPath('code', 'INVOICE_CANCELLED');

    expect($this->billing->refresh()->remarks)->toBe('Fasting')
        ->and($otherLine->refresh()->proxy_name)->toBeNull()
        ->and(BillingChange::query()->count())->toBe(0);
});

it('lets only staff granted sh.billing.update in the bill\'s branch update it', function () {
    $cashier = User::factory()->create();
    grantInBranch($cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCreate);

    orderUpdate($this, $this->billing, ['remarks' => 'Changed'], $cashier)->assertForbidden();

    expect($this->billing->refresh()->remarks)->toBe('Fasting');
});
