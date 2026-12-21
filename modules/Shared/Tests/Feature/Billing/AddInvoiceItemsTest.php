<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingItemStatus;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingItemAdd);
    $this->inCharge = User::factory()->create();
    grantInBranch(
        $this->inCharge, $this->branch,
        SharedPermission::BillingView, SharedPermission::BillingItemAdd, SharedPermission::BillingItemAddApprove,
        SharedPermission::BillingDiscountApproveStaff,
    );
    // Exams added to a bill whose policy needs approval are discounted at its rates, pending.
    DiscountPolicy::factory()->percents(['pathology_regular' => 25])->create(['code' => DiscountPolicy::GENERAL, 'name' => 'General Patient']);
});

/**
 * A bill of one 500 tk exam at the bill's 10% pathology rate (50 tk off), payable 450 tk, `$paid` paisa paid.
 *
 * @param  array<string, mixed>  $discount  overrides of the bill's discount record
 * @return array{0: Billing, 1: BillingItem}
 */
function billOfOneExam(TestCase $test, int $paid, array $discount = []): array
{
    $billing = Billing::factory()->create([
        'branch_id' => $test->branch->id, 'subtotal_amount' => 50000, 'discount_amount' => 5000, 'amount' => 45000,
        'paid_amount' => $paid, 'payment_status' => $paid >= 45000 ? PaymentStatus::Paid : PaymentStatus::Due,
    ]);
    $billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, $paid, $test->cashier);
    BillingDiscount::query()->create([
        'billing_id' => $billing->id, 'discount_policy_id' => DiscountPolicy::factory()->create()->id, 'name' => 'General Patient',
        'rates' => ['pathology_regular' => 1000], 'amount' => 5000, ...$discount,
    ]);
    $exam = BillingItem::factory()->create([
        'billing_id' => $billing->id, 'test_item_id' => TestItem::factory()->create(['rate' => 50000])->id,
        'rate' => 50000, 'amount' => 50000, 'discount_rate_bp' => 1000, 'discount_amount' => 5000, 'net_amount' => 45000,
    ]);

    return [$billing, $exam];
}

/**
 * @param  list<array{test_item_id: int, quantity?: int}>  $items
 * @param  array<string, mixed>  $payment  the payment method and its details; cash when empty
 */
function addItems(TestCase $test, Billing $billing, array $items, int $paid = 0, ?User $user = null, ?string $key = null, array $payment = []): TestResponse
{
    return signInToBranch($test, $user ?? $test->cashier, $test->branch)->postJson("/api/billing/invoices/{$billing->id}/items", [
        'idempotency_key' => $key ?? (string) Str::uuid(),
        'items' => $items,
        'paid_amount' => $paid,
        ...$payment,
    ]);
}

it('adds an exam with its vacuette at the bill\'s discount, takes part of it in cash and prints the new lines only', function () {
    [$billing, $oldExam] = billOfOneExam($this, 45000);
    $needle = TestItem::factory()->consumable(ConsumableType::Needle)->create(['rate' => 2000]);
    $tube = TestItem::factory()->consumable(ConsumableType::Tube)->create(['rate' => 3000]);
    $cbc = TestItem::factory()->collection([$tube, $needle])->create(['rate' => 30000]);
    $session = signInToBranch($this, $this->cashier, $this->branch);

    $session->postJson("/api/billing/invoices/{$billing->id}/items/collection-items", ['items' => [['test_item_id' => $cbc->id]]])
        ->assertOk()
        ->assertJsonPath('data.0.id', $needle->id)
        ->assertJsonPath('data.1.id', $tube->id);

    $lines = [['test_item_id' => $cbc->id], ['test_item_id' => $needle->id], ['test_item_id' => $tube->id]];
    $session->postJson("/api/billing/invoices/{$billing->id}/items/quote", ['items' => $lines])
        ->assertOk()
        ->assertJsonPath('data.items.0.discount_amount', 3000)
        ->assertJsonPath('data.items.0.net_amount', 27000)
        ->assertJsonPath('data.added', ['subtotal_amount' => 35000, 'discount_amount' => 3000, 'amount' => 32000])
        ->assertJsonPath('data.bill.amount', 77000)
        ->assertJsonPath('data.bill.due_amount', 32000)
        ->assertJsonPath('data.requires_approval', false);

    $key = (string) Str::uuid();
    $response = addItems($this, $billing, $lines, paid: 20000, key: $key)
        ->assertOk()
        ->assertJsonPath('data.amount', 77000)
        ->assertJsonPath('data.paid_amount', 65000)
        ->assertJsonPath('data.due_amount', 12000)
        ->assertJsonPath('data.payment_status', 'due')
        ->assertJsonPath('data.changes.0.kind', 'items_added')
        ->assertJsonPath('data.changes.0.approval', null)
        ->assertJsonPath('data.changes.0.details.new.added_items.0.code', $cbc->code);
    $changeId = $response->json('data.added_change_id');

    // A resubmit adds nothing and takes no more cash.
    addItems($this, $billing, $lines, paid: 20000, key: $key)->assertOk()->assertJsonPath('data.added_change_id', $changeId);

    expect(BillingItem::query()->where('added_in_change_id', $changeId)->pluck('test_item_id')->all())->toBe([$cbc->id, $needle->id, $tube->id])
        ->and($oldExam->refresh()->discount_amount)->toBe(5000)
        ->and(BillingPayment::query()->where('kind', BillingPaymentKind::DueCollection)->sole()->only(['amount', 'billing_change_id']))
        ->toBe(['amount' => 20000, 'billing_change_id' => $changeId])
        ->and(AuditLog::query()->where('action', 'billing.items_added')->sole()->new_values)->toMatchArray(['amount' => 77000, 'paid_now' => 20000]);

    $renders = new ArrayObject;
    $renderer = Mockery::mock(PdfRenderer::class);
    $renderer->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use ($renders): string {
        $renders[] = $data;

        return '%PDF-1.4';
    });
    app()->instance(PdfRenderer::class, $renderer);

    // The cashier holds no print permission: whoever adds exams prints what the add hands over.
    $session->postJson("/api/billing/invoices/{$billing->id}/changes/{$changeId}/print")->assertOk();
    $session->postJson("/api/billing/invoices/{$billing->id}/changes/{$changeId}/print")
        ->assertUnprocessable()->assertJsonPath('code', 'REPRINT_REASON_REQUIRED');

    expect(array_column($renders[0]['customerCopy']['items'], 'code'))->toContain($oldExam->testItem->code, $cbc->code)
        ->and(array_column(array_merge(...array_column($renders[0]['copies'], 'items')), 'code'))->toBe([$cbc->code]);
});

it('floors the bill to 10 taka down with the new lines, never taking back what the bill already gave', function () {
    // 640 tk at 10% is 576 tk, billed at 570 tk: the bill already gave 6 tk.
    [$billing, $oldExam] = billOfOneExam($this, 0);
    $oldExam->update(['rate' => 64000, 'amount' => 64000, 'discount_amount' => 7000, 'rounding_discount_amount' => 600, 'net_amount' => 57000]);
    $billing->update(['subtotal_amount' => 64000, 'discount_amount' => 7000, 'amount' => 57000, 'paid_amount' => 57000, 'payment_status' => PaymentStatus::Paid]);
    // 139 tk at 10% is 125.10 tk: the bill comes to 690 tk (the exam 120 tk), not 700 tk.
    $exam = TestItem::factory()->create(['rate' => 13900]);

    addItems($this, $billing, [['test_item_id' => $exam->id]], paid: 12000)
        ->assertOk()->assertJsonPath('data.amount', 69000)->assertJsonPath('data.due_amount', 0);

    expect($oldExam->refresh()->only(['discount_amount', 'rounding_discount_amount', 'net_amount']))
        ->toBe(['discount_amount' => 7000, 'rounding_discount_amount' => 600, 'net_amount' => 57000])
        ->and(BillingItem::query()->where('test_item_id', $exam->id)->value('net_amount'))->toBe(12000);
});

it('discounts exams added to a bill whose policy needs approval at General Patient\'s rates, pending, each add decided on its own', function () {
    [$billing, $oldExam] = billOfOneExam($this, 45000, [
        'approval' => DiscountApproval::Staff, 'approval_status' => DiscountApprovalStatus::Approved, 'requested_amount' => 5000,
    ]);
    $first = TestItem::factory()->create(['rate' => 40000]);
    $second = TestItem::factory()->create(['rate' => 20000]);

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/items/quote", ['items' => [['test_item_id' => $first->id]]])
        ->assertOk()
        ->assertJsonPath('data.discount_name', 'General Patient')
        ->assertJsonPath('data.requires_approval', true)
        ->assertJsonPath('data.items.0.discount_amount', 10000);
    addItems($this, $billing, [['test_item_id' => $first->id]])->assertOk()->assertJsonPath('data.changes.0.approval.status', 'pending');
    $response = addItems($this, $billing, [['test_item_id' => $second->id]])
        ->assertOk()
        ->assertJsonPath('data.changes.0.approval.requested_amount', 5000)
        ->assertJsonPath('data.amount', 90000);
    [$secondAdd, $firstAdd] = [$response->json('data.changes.0.id'), $response->json('data.changes.1.id')];

    signInToBranch($this, $this->inCharge, $this->branch)->getJson('/api/billing/item-addition-approvals')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.invoice.discount_name', 'General Patient')
        ->assertJsonPath('data.1.limits.base_amount', 40000);

    // Exam Cancel waits until every discount on the bill is decided.
    grantInBranch($this->inCharge, $this->branch, SharedPermission::BillingItemCancel);
    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/items/cancel", ['item_ids' => [$oldExam->id], 'reason' => 'Not needed'])
        ->assertConflict()->assertJsonPath('code', 'APPROVAL_PENDING');

    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/changes/{$firstAdd}/approve", ['amount' => 1000])
        ->assertOk()->assertJsonPath('data.amount', 99000);
    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/changes/{$secondAdd}/reject", ['remark' => 'Not a staff test'])
        ->assertOk()->assertJsonPath('data.amount', 104000)->assertJsonPath('data.due_amount', 59000);
    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/changes/{$secondAdd}/approve")
        ->assertConflict()->assertJsonPath('code', 'DISCOUNT_ALREADY_DECIDED');

    expect(BillingChange::query()->find($firstAdd)->only(['approval_status', 'approved_discount_amount']))
        ->toBe(['approval_status' => DiscountApprovalStatus::Approved, 'approved_discount_amount' => 1000])
        ->and(BillingItem::query()->where('test_item_id', $second->id)->value('discount_amount'))->toBe(0)
        ->and($oldExam->refresh()->discount_amount)->toBe(5000);
});

it('keeps an add\'s discount when the bill\'s own pending discount is decided', function () {
    [$billing, $oldExam] = billOfOneExam($this, 0, [
        'approval' => DiscountApproval::Staff, 'approval_status' => DiscountApprovalStatus::Pending, 'requested_amount' => 5000,
    ]);
    $exam = TestItem::factory()->create(['rate' => 40000]);

    addItems($this, $billing, [['test_item_id' => $exam->id]])->assertOk()->assertJsonPath('data.amount', 75000);

    signInToBranch($this, $this->inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/discount/reject", ['remark' => 'No staff discount'])
        ->assertOk()->assertJsonPath('data.amount', 80000);

    expect($oldExam->refresh()->discount_amount)->toBe(0)
        ->and(BillingItem::query()->where('test_item_id', $exam->id)->value('discount_amount'))->toBe(10000);
});

it('discounts exams added to a bill without a policy at General Patient\'s rates, final', function () {
    [$billing] = billOfOneExam($this, 45000);
    BillingDiscount::query()->where('billing_id', $billing->id)->delete();
    $exam = TestItem::factory()->create(['rate' => 40000]);

    addItems($this, $billing, [['test_item_id' => $exam->id]])
        ->assertOk()->assertJsonPath('data.amount', 75000)->assertJsonPath('data.changes.0.approval', null);
});

it('re-adds a cancelled exam, but refuses one already on the bill, a record-opening item and a missing vacuette', function () {
    [$billing, $oldExam] = billOfOneExam($this, 45000);

    addItems($this, $billing, [['test_item_id' => $oldExam->test_item_id]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.test_item_id');
    addItems($this, $billing, [['test_item_id' => TestItem::factory()->bloodBank()->create()->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.test_item_id');
    $needle = TestItem::factory()->consumable(ConsumableType::Needle)->create();
    $tube = TestItem::factory()->consumable(ConsumableType::Tube)->create();
    addItems($this, $billing, [['test_item_id' => TestItem::factory()->collection([$tube, $needle])->create()->id]])
        ->assertUnprocessable()->assertJsonPath('code', 'COLLECTION_ITEMS_MISMATCH');

    $oldExam->update(['status' => BillingItemStatus::Cancelled, 'cancelled_at' => now()]);
    $billing->update(['subtotal_amount' => 0, 'discount_amount' => 0, 'amount' => 0]);
    addItems($this, $billing, [['test_item_id' => $oldExam->test_item_id]], paid: 0)
        ->assertOk()->assertJsonPath('data.amount', 45000)->assertJsonPath('data.refund_due_amount', 0);
});

it('takes at most the new due, the whole of it where no due is allowed, and refuses a cancelled bill', function () {
    [$billing] = billOfOneExam($this, 45000);
    $exam = TestItem::factory()->create(['rate' => 30000]);

    addItems($this, $billing, [['test_item_id' => $exam->id]], paid: 30000)
        ->assertUnprocessable()->assertJsonPath('code', 'PAYMENT_EXCEEDS_DUE');

    $billing->update(['patient_type' => PatientType::Corporate]);
    addItems($this, $billing, [['test_item_id' => $exam->id]], paid: 10000)
        ->assertUnprocessable()->assertJsonPath('code', 'DUE_NOT_ALLOWED');

    $billing->update(['status' => BillingStatus::Cancelled, 'cancelled_at' => now()]);
    addItems($this, $billing, [['test_item_id' => $exam->id]])->assertConflict()->assertJsonPath('code', 'INVOICE_CANCELLED');

    expect(BillingChange::query()->count())->toBe(0);
});

it('takes the added exams\' payment by Other Payment, more than 0 with its provider and transaction id', function () {
    [$billing] = billOfOneExam($this, 45000);
    $exam = TestItem::factory()->create(['rate' => 30000]);
    $other = ['payment_method' => 'other', 'payment_provider' => 'ucb_card', 'transaction_id' => 'CRD-5521'];

    addItems($this, $billing, [['test_item_id' => $exam->id]], paid: 10000, payment: ['payment_method' => 'other'])
        ->assertUnprocessable()->assertJsonValidationErrors(['payment_provider', 'transaction_id']);
    addItems($this, $billing, [['test_item_id' => $exam->id]], payment: $other)
        ->assertUnprocessable()->assertJsonValidationErrors(['paid_amount']);
    expect(BillingChange::query()->count())->toBe(0);

    addItems($this, $billing, [['test_item_id' => $exam->id]], paid: 10000, payment: $other)->assertOk();

    expect(BillingPayment::query()->where('kind', BillingPaymentKind::DueCollection)->sole())
        ->method->toBe(PaymentMethod::Other)
        ->provider->toBe(PaymentProvider::UcbCard)
        ->transaction_id->toBe('CRD-5521')
        ->amount->toBe(10000);
});

it('needs the Exam Add permission to add, and the approve permission to list and decide', function () {
    [$billing] = billOfOneExam($this, 45000);
    $viewer = User::factory()->create();
    grantInBranch($viewer, $this->branch, SharedPermission::BillingView);

    addItems($this, $billing, [['test_item_id' => TestItem::factory()->create()->id]], user: $viewer)->assertForbidden();
    signInToBranch($this, $this->cashier, $this->branch)->getJson('/api/billing/item-addition-approvals')->assertForbidden();
});
