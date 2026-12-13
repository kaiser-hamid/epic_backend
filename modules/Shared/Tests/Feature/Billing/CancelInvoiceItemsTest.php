<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingItemStatus;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->inCharge = User::factory()->create(['name' => 'Nasima Akter']);
    grantInBranch($this->inCharge, $this->branch, SharedPermission::BillingView, SharedPermission::BillingItemCancel, SharedPermission::BillingRefund);
});

/**
 * A cash bill of three exams (codes EXA, EXB, EXC plus the bill id) with a policy discount: A 500 tk (50 tk off), B 300 tk (30 tk off), C 205 tk (none; it
 * took the 5 tk cut to the 10 taka floor). Payable 920 tk, `$paid` paisa paid at the counter.
 *
 * @return array{0: Billing, 1: BillingItem, 2: BillingItem, 3: BillingItem}
 */
function billOfThreeExams(TestCase $test, int $paid): array
{
    $billing = Billing::factory()->create([
        'branch_id' => $test->branch->id, 'subtotal_amount' => 100500, 'discount_amount' => 8500, 'amount' => 92000,
        'paid_amount' => $paid, 'payment_status' => $paid >= 92000 ? PaymentStatus::Paid : PaymentStatus::Due,
    ]);
    $billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, $paid, $test->inCharge);
    BillingDiscount::query()->create([
        'billing_id' => $billing->id, 'discount_policy_id' => DiscountPolicy::factory()->create()->id, 'name' => 'Staff', 'rates' => [],
        'amount' => 8000,
    ]);
    $line = fn (string $code, int $amount, int $discount, int $rounding = 0): BillingItem => BillingItem::factory()->create([
        'billing_id' => $billing->id, 'test_item_id' => TestItem::factory()->create(['code' => $code.$billing->id, 'rate' => $amount])->id,
        'rate' => $amount, 'amount' => $amount, 'discount_amount' => $discount, 'rounding_discount_amount' => $rounding,
        'net_amount' => $amount - $discount,
    ]);

    return [$billing, $line('EXA', 50000, 5000), $line('EXB', 30000, 3000), $line('EXC', 20500, 500, 500)];
}

/**
 * @param  list<int>  $itemIds
 */
function cancelItems(TestCase $test, Billing $billing, array $itemIds, ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->inCharge, $test->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/items/cancel", ['item_ids' => $itemIds, 'reason' => 'Doctor dropped the test']);
}

it('takes an exam off a paid bill, repricing the rest at their own discount, and the overpayment is refunded', function () {
    [$billing, , $examB] = billOfThreeExams($this, 92000);
    $renders = new ArrayObject;
    $renderer = Mockery::mock(PdfRenderer::class);
    $renderer->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use ($renders): string {
        $renders[] = $data;

        return '%PDF-1.4';
    });
    app()->instance(PdfRenderer::class, $renderer);

    cancelItems($this, $billing, [$examB->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.subtotal_amount', 70500)
        ->assertJsonPath('data.discount_amount', 5500)
        ->assertJsonPath('data.amount', 65000)
        ->assertJsonPath('data.due_amount', 0)
        ->assertJsonPath('data.refund_due_amount', 27000)
        ->assertJsonPath('data.items.1.status', 'cancelled')
        ->assertJsonPath('data.items.1.cancellation.reason', 'Doctor dropped the test')
        ->assertJsonPath('data.changes.0.kind', 'items_cancelled')
        ->assertJsonPath('data.changes.0.details.new.cancelled_items.0.code', 'EXB'.$billing->id)
        ->assertJsonPath('data.changes.0.details.old.amount', 92000);

    expect($billing->discount()->value('amount'))->toBe(5000)
        ->and($examB->refresh()->cancelled_by)->toBe($this->inCharge->id)
        ->and(AuditLog::query()->where('action', 'billing.items_cancelled')->sole()->new_values)
        ->toMatchArray(['amount' => 65000, 'refund_due_amount' => 27000, 'cancelled_item_ids' => [$examB->id]]);

    signInToBranch($this, $this->inCharge, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/refunds", [
        'idempotency_key' => (string) Str::uuid(), 'amount' => 27000,
    ])->assertOk()->assertJsonPath('data.paid_amount', 65000)->assertJsonPath('data.refund_due_amount', 0)->assertJsonPath('data.payment_status', 'paid');

    signInToBranch($this, $this->inCharge, $this->branch)->getJson("/api/billing/invoices/{$billing->id}/preview/customer-copy")->assertOk();
    expect(array_column($renders[0]['customerCopy']['items'], 'code'))->toBe(['EXA'.$billing->id, 'EXC'.$billing->id]);
});

it('lowers the due first, so a bill not paid in full owes nothing back', function () {
    [$billing, , $examB] = billOfThreeExams($this, 50000);

    cancelItems($this, $billing, [$examB->id])
        ->assertOk()
        ->assertJsonPath('data.amount', 65000)
        ->assertJsonPath('data.due_amount', 15000)
        ->assertJsonPath('data.refund_due_amount', 0)
        ->assertJsonPath('data.payment_status', 'due');
});

it('refuses a cancelled bill, a pending discount, an online bill awaiting its link, and leaving no exam', function () {
    [$cancelled, $line] = billOfThreeExams($this, 92000);
    $cancelled->update(['status' => BillingStatus::Cancelled, 'cancelled_at' => now()]);
    cancelItems($this, $cancelled, [$line->id])->assertConflict()->assertJsonPath('code', 'INVOICE_CANCELLED');

    [$pending, $line] = billOfThreeExams($this, 50000);
    $pending->discount()->update(['approval_status' => DiscountApprovalStatus::Pending]);
    cancelItems($this, $pending, [$line->id])->assertConflict()->assertJsonPath('code', 'APPROVAL_PENDING');

    [$online, $line] = billOfThreeExams($this, 0);
    $online->update(['payment_method' => PaymentMethod::Online, 'payment_status' => PaymentStatus::AwaitingPayment, 'online_payable_amount' => 92000]);
    cancelItems($this, $online, [$line->id])->assertConflict()->assertJsonPath('code', 'ONLINE_PAYMENT_PENDING');

    [$whole, $examA, $examB, $examC] = billOfThreeExams($this, 92000);
    cancelItems($this, $whole, [$examA->id, $examB->id, $examC->id])->assertUnprocessable()->assertJsonPath('code', 'USE_ORDER_CANCEL');

    expect(BillingItem::query()->where('status', BillingItemStatus::Cancelled)->count())->toBe(0);
});

it('keeps urgent tests matched by the urgent delivery item: cancelling the urgent test needs the item cancelled too', function () {
    [$billing, $examA] = billOfThreeExams($this, 92000);
    $examA->update(['delivery_status' => DeliveryStatus::Urgent]);
    $urgentItem = BillingItem::factory()->create([
        'billing_id' => $billing->id, 'test_item_id' => TestItem::factory()->urgentDelivery(1, 1)->create()->id,
    ]);

    cancelItems($this, $billing, [$examA->id])->assertUnprocessable()->assertJsonPath('code', 'URGENT_DELIVERY_MISMATCH');
    cancelItems($this, $billing, [$examA->id, $urgentItem->id])->assertOk()->assertJsonPath('data.items.0.status', 'cancelled');
});

it('refuses a line of another bill or one already cancelled', function () {
    [$billing, $examA] = billOfThreeExams($this, 92000);
    [, $otherLine] = billOfThreeExams($this, 92000);
    cancelItems($this, $billing, [$examA->id])->assertOk();

    cancelItems($this, $billing, [$otherLine->id])->assertUnprocessable()->assertJsonValidationErrors(['item_ids.0' => 'not on this invoice']);
    cancelItems($this, $billing, [$examA->id])->assertUnprocessable()->assertJsonValidationErrors(['item_ids.0' => 'already cancelled']);
});

it('lets only staff with sh.billing.item.cancel in the bill\'s branch cancel exams', function () {
    [$billing, $examA] = billOfThreeExams($this, 92000);
    $cashier = User::factory()->create();
    grantInBranch($cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCancel);

    cancelItems($this, $billing, [$examA->id], $cashier)->assertForbidden();

    expect($examA->refresh()->status)->toBe(BillingItemStatus::Active);
});
