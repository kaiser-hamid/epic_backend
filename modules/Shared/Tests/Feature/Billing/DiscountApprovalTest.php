<?php

use Illuminate\Support\Str;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);
    $this->inCharge = User::factory()->create(['name' => 'Cash In-charge']);
    grantInBranch($this->inCharge, $this->branch, SharedPermission::BillingView, SharedPermission::BillingDiscountApproveRequested);
});

/**
 * A cash bill of two tests (600 + 400 tk) with a requested 200 tk discount waiting for approval: payable 800 tk,
 * 500 tk paid, 300 tk due.
 */
function billWithRequestedDiscount(TestCase $test): Billing
{
    $policy = DiscountPolicy::factory()->ofType(PatientType::General)->custom()->needsApproval(DiscountApproval::Requested)
        ->create(['name' => 'Requested Discount']);

    $id = signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'patient_id' => PatientMaster::factory()->create()->id,
        'items' => [
            ['test_item_id' => TestItem::factory()->create(['rate' => 60000])->id],
            ['test_item_id' => TestItem::factory()->create(['rate' => 40000])->id],
        ],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => now()->toIso8601String(),
        'discount_policy_id' => $policy->id,
        'custom_discount_amount' => 20000,
        'paid_amount' => 50000,
    ])->assertCreated()
        ->assertJsonPath('data.amount', 80000)
        ->assertJsonPath('data.discount.approval_status', 'pending')
        ->assertJsonPath('data.allowed_actions', ['print', 'cancel'])
        ->json('data.id');

    return Billing::findOrFail($id);
}

it('approves the discount as requested or changed, by at most the due, and reprices the bill', function (array $decision, int $amount, string $paymentStatus) {
    $billing = billWithRequestedDiscount($this);

    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/discount/approve", [...$decision, 'remark' => 'AGM approved by phone'])
        ->assertOk()
        ->assertJsonPath('data.amount', $amount)
        ->assertJsonPath('data.discount_amount', 100000 - $amount)
        ->assertJsonPath('data.due_amount', $amount - 50000)
        ->assertJsonPath('data.payment_status', $paymentStatus)
        ->assertJsonPath('data.discount.approval_status', 'approved')
        ->assertJsonPath('data.discount.requested_amount', 20000)
        ->assertJsonPath('data.discount.approved_amount', 100000 - $amount)
        ->assertJsonPath('data.discount.decided_by.name', 'Cash In-charge')
        ->assertJsonPath('data.discount.decision_remark', 'AGM approved by phone');

    expect($billing->items()->sum('net_amount'))->toBe($amount)
        ->and(AuditLog::where('action', AuditAction::InvoiceDiscountApproved)->sole()->new_values['amount'])->toBe($amount);
})->with([
    'as requested' => [[], 80000, 'due'],
    'smaller' => [['amount' => 10000], 90000, 'due'],
    'as a percent of the tests' => [['rate_bp' => 3000], 70000, 'due'],
    'up to the due' => [['amount' => 50000], 50000, 'paid'],
]);

it('refuses a discount larger than the due, leaving the bill as it was', function () {
    $billing = billWithRequestedDiscount($this);

    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/discount/approve", ['amount' => 50100])
        ->assertUnprocessable()
        ->assertJson(['code' => 'DISCOUNT_EXCEEDS_DUE', 'max_amount' => 50000]);

    expect($billing->refresh()->amount)->toBe(80000)
        ->and($billing->discount->approval_status->value)->toBe('pending');
});

it('rejects the discount with a reason, making it due, and decides only once', function () {
    $billing = billWithRequestedDiscount($this);
    $inCharge = fn () => signInToBranch($this, $this->inCharge, $this->branch);

    $inCharge()->postJson("/api/billing/invoices/{$billing->id}/discount/reject", [])->assertJsonValidationErrors('remark');
    $inCharge()->postJson("/api/billing/invoices/{$billing->id}/discount/reject", ['remark' => 'Not authorised'])
        ->assertOk()
        ->assertJsonPath('data.amount', 100000)
        ->assertJsonPath('data.due_amount', 50000)
        ->assertJsonPath('data.discount.amount', 0)
        ->assertJsonPath('data.discount.approval_status', 'rejected')
        ->assertJsonPath('data.discount.decision_remark', 'Not authorised');

    $inCharge()->postJson("/api/billing/invoices/{$billing->id}/discount/approve")
        ->assertStatus(409)->assertJson(['code' => 'DISCOUNT_ALREADY_DECIDED']);
    expect(AuditLog::where('action', AuditAction::InvoiceDiscountRejected)->count())->toBe(1);
});

it('lets only staff holding that discount\'s approval permission in the bill\'s branch decide it', function () {
    $billing = billWithRequestedDiscount($this);
    $otherApprover = User::factory()->create();
    grantInBranch($otherApprover, $this->branch, SharedPermission::BillingDiscountApproveVendor);
    $otherBranch = Branch::factory()->create();
    grantInBranch($this->inCharge, $otherBranch, SharedPermission::BillingDiscountApproveRequested);

    signInToBranch($this, $otherApprover, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/discount/approve")->assertForbidden();
    signInToBranch($this, $this->inCharge, $otherBranch)->postJson("/api/billing/invoices/{$billing->id}/discount/approve")->assertForbidden();
    signInToBranch($this, $this->cashier, $this->branch)->getJson('/api/billing/discount-approvals')->assertForbidden();

    expect($billing->refresh()->discount->approval_status->value)->toBe('pending');
});

it('lists the branch\'s bill discounts and Exam Adds the user may decide, newest first, pending by default', function () {
    $pending = billWithRequestedDiscount($this);
    $rejected = billWithRequestedDiscount($this);
    $rejected->discount->update(['approval_status' => 'rejected']);
    $vendor = billWithRequestedDiscount($this);
    $vendor->discount->update(['approval' => DiscountApproval::Vendor]);
    $examAdd = $pending->changes()->create([
        'branch_id' => $this->branch->id, 'kind' => InvoiceChangeKind::ItemsAdded, 'created_by' => $this->cashier->id,
        'approval_status' => DiscountApprovalStatus::Pending, 'requested_discount_amount' => 2500,
        'details' => ['discount_name' => 'General Patient'],
    ]);
    $examAdd->update(['created_at' => now()->addMinute()]);
    $examAddApprover = User::factory()->create();
    grantInBranch($examAddApprover, $this->branch, SharedPermission::BillingItemAddApprove);
    grantInBranch($this->inCharge, $this->branch, SharedPermission::BillingItemAddApprove);
    $list = fn (string $query = '', ?User $user = null) => signInToBranch($this, $user ?? $this->inCharge, $this->branch)
        ->getJson('/api/billing/discount-approvals'.$query);

    expect($list()->assertOk()->json('data.*.key'))->toBe(["exam_add:{$examAdd->id}", "invoice_discount:{$pending->id}"])
        ->and($list()->json('data.*.type_label'))->toBe(['Exam Add', 'Bill discount'])
        ->and($list()->json('data.0.exam_add.invoice.discount_name'))->toBe('General Patient')
        ->and($list()->json('data.1.invoice.allowed_actions'))->toBe(['print', 'approve_discount', 'reject_discount'])
        ->and($list()->json('data.1.invoice.discount_limits'))->toBe(['base_amount' => 100000, 'max_amount' => 50000])
        ->and($list()->json('meta.row_count'))->toBe(2)
        ->and($list('?filter[status]=rejected')->assertOk()->json('data.*.key'))->toBe(["invoice_discount:{$rejected->id}"])
        // Each kind only for staff who may decide it.
        ->and($list(user: $examAddApprover)->assertOk()->json('data.*.key'))->toBe(["exam_add:{$examAdd->id}"]);
    $list('?filter[status]=not_required')->assertJsonValidationErrors('filter.status');
});
