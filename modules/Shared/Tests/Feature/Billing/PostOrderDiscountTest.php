<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->inCharge = User::factory()->create();
    grantInBranch(
        $this->inCharge, $this->branch,
        SharedPermission::BillingView, SharedPermission::BillingDiscountChange, SharedPermission::BillingItemAddApprove,
    );
});

/**
 * A bill of two exams (3,000 + 2,000 tk) at General Patient's 25 % (1,250 tk off): payable 3,750 tk, `$paid` paisa paid.
 *
 * @param  array<string, mixed>  $discount  overrides of the bill's discount record
 */
function generalBillOfTwoExams(TestCase $test, int $paid, array $discount = []): Billing
{
    $billing = Billing::factory()->create([
        'branch_id' => $test->branch->id, 'subtotal_amount' => 500000, 'discount_amount' => 125000, 'amount' => 375000,
        'paid_amount' => $paid, 'payment_status' => $paid >= 375000 ? PaymentStatus::Paid : PaymentStatus::Due,
    ]);
    $billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, $paid, $test->inCharge);
    BillingDiscount::query()->create([
        'billing_id' => $billing->id, 'discount_policy_id' => DiscountPolicy::factory()->create()->id, 'name' => 'General Patient',
        'rates' => ['pathology_regular' => 2500], 'amount' => 125000, ...$discount,
    ]);

    foreach ([300000, 200000] as $amount) {
        BillingItem::factory()->create([
            'billing_id' => $billing->id, 'test_item_id' => TestItem::factory()->create(['rate' => $amount])->id,
            'rate' => $amount, 'amount' => $amount, 'discount_rate_bp' => 2500, 'discount_amount' => $amount / 4,
            'net_amount' => $amount * 3 / 4,
        ]);
    }

    return $billing;
}

/**
 * @param  array<string, mixed>  $discount  `amount` (paisa) or `rate_bp`
 */
function changeDiscount(TestCase $test, Billing $billing, array $discount, ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->inCharge, $test->branch)->putJson("/api/billing/invoices/{$billing->id}/discount", [
        'idempotency_key' => (string) Str::uuid(),
        'reason' => 'Approved by the in-charge',
        ...$discount,
    ]);
}

it('adds an extra discount on top of the policy, as an amount or a % of the bill, each one replacing the last', function () {
    $billing = generalBillOfTwoExams($this, 100000);

    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/discount/quote", ['amount' => 75000])
        ->assertOk()
        ->assertJsonPath('data.base_amount', 500000)
        ->assertJsonPath('data.extra_percent', 15)
        ->assertJsonPath('data.bill.amount', 300000)
        ->assertJsonPath('data.bill.due_amount', 200000);

    changeDiscount($this, $billing, ['amount' => 75000])
        ->assertOk()
        ->assertJsonPath('data.amount', 300000)
        ->assertJsonPath('data.extra_discount_amount', 75000)
        ->assertJsonPath('data.discount.name', 'General Patient')
        ->assertJsonPath('data.changes.0.kind', InvoiceChangeKind::DiscountChanged->value);

    // Shared by line amount, on top of each line's 25 %; the policy's part stays.
    expect(BillingItem::query()->orderBy('id')->get(['extra_discount_amount', 'discount_amount', 'net_amount'])->toArray())->toBe([
        ['extra_discount_amount' => 45000, 'discount_amount' => 120000, 'net_amount' => 180000],
        ['extra_discount_amount' => 30000, 'discount_amount' => 80000, 'net_amount' => 120000],
    ])->and($billing->discount->refresh()->amount)->toBe(125000);

    // 10 % of the 5,000 tk bill replaces the 750 tk; 0 takes the extra discount off.
    changeDiscount($this, $billing, ['rate_bp' => 1000])->assertOk()
        ->assertJsonPath('data.amount', 325000)->assertJsonPath('data.extra_discount_amount', 50000);
    changeDiscount($this, $billing, ['amount' => 0])->assertOk()
        ->assertJsonPath('data.amount', 375000)->assertJsonPath('data.extra_discount_amount', 0);

    $first = BillingChange::query()->where('kind', InvoiceChangeKind::DiscountChanged)->oldest('id')->first();

    expect($first->details['old'])->toMatchArray(['amount' => 375000, 'extra_discount_amount' => 0])
        ->and($first->details['new'])->toMatchArray(['amount' => 300000, 'extra_discount_amount' => 75000, 'extra_discount_rate_bp' => null])
        ->and(AuditLog::query()->where('action', 'billing.invoice_discount_changed')->count())->toBe(3);
});

it('never takes the payable below what was paid, and waits for the bill\'s own pending discount', function () {
    $billing = generalBillOfTwoExams($this, 350000);

    changeDiscount($this, $billing, ['amount' => 30000])
        ->assertUnprocessable()->assertJsonPath('code', 'DISCOUNT_EXCEEDS_DUE')->assertJsonPath('max_amount', 25000);
    changeDiscount($this, $billing, ['amount' => 25000])->assertOk()->assertJsonPath('data.amount', 350000);

    $billing->discount->update(['approval' => DiscountApproval::Staff, 'approval_status' => DiscountApprovalStatus::Pending]);
    changeDiscount($this, $billing, ['amount' => 0])->assertConflict()->assertJsonPath('code', 'APPROVAL_PENDING');
});

it('gives no extra discount on a bill with nothing due, but still closes its pending Exam Adds as they are', function () {
    $billing = generalBillOfTwoExams($this, 375000);
    $client = signInToBranch($this, $this->inCharge, $this->branch);

    $client->postJson("/api/billing/invoices/{$billing->id}/discount/quote", ['amount' => 10000])
        ->assertConflict()->assertJsonPath('code', 'INVOICE_HAS_NO_DUE');
    changeDiscount($this, $billing, ['rate_bp' => 500])->assertConflict()->assertJsonPath('code', 'INVOICE_HAS_NO_DUE');

    $examAdd = $billing->changes()->create([
        'branch_id' => $this->branch->id, 'kind' => InvoiceChangeKind::ItemsAdded, 'created_by' => $this->inCharge->id,
        'approval_status' => DiscountApprovalStatus::Pending, 'requested_discount_amount' => 50000, 'details' => [],
    ]);
    changeDiscount($this, $billing, ['amount' => 0])->assertOk()->assertJsonPath('data.amount', 375000);

    expect($examAdd->refresh()->approval_status)->toBe(DiscountApprovalStatus::Approved);
});

it('closes the bill\'s pending Exam Add discounts as approved', function () {
    $billing = generalBillOfTwoExams($this, 0, ['approval' => DiscountApproval::Staff, 'approval_status' => DiscountApprovalStatus::Approved]);
    $examAdd = $billing->changes()->create([
        'branch_id' => $this->branch->id, 'kind' => InvoiceChangeKind::ItemsAdded, 'created_by' => $this->inCharge->id,
        'approval_status' => DiscountApprovalStatus::Pending, 'requested_discount_amount' => 50000, 'details' => [],
    ]);
    BillingItem::query()->orderByDesc('id')->first()->update(['added_in_change_id' => $examAdd->id]);

    changeDiscount($this, $billing, ['amount' => 25000])->assertOk();

    expect($examAdd->refresh()->only(['approval_status', 'approved_discount_amount', 'decided_by']))
        ->toBe(['approval_status' => DiscountApprovalStatus::Approved, 'approved_discount_amount' => 50000, 'decided_by' => $this->inCharge->id]);
    signInToBranch($this, $this->inCharge, $this->branch)->getJson('/api/billing/item-addition-approvals')
        ->assertOk()->assertJsonCount(0, 'data');
});

it('needs the Post Order Discount permission in the bill\'s branch', function () {
    $billing = generalBillOfTwoExams($this, 0);
    $cashier = User::factory()->create();
    grantInBranch($cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingItemAdd);

    changeDiscount($this, $billing, ['amount' => 10000], $cashier)->assertForbidden();
    signInToBranch($this, $cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/discount/quote", ['amount' => 10000])->assertForbidden();
});
