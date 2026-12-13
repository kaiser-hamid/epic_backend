<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create(['name' => 'Karim Mia']);
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingPrint, SharedPermission::BillingRefund,
        SharedPermission::BillingRefundDueView, SharedPermission::BillingRefundDoneView);

    // A 500 taka cash bill paid in full when it was saved, then cancelled: 500 taka refund due.
    $this->billing = paidBill($this);
    $this->billing->update(['status' => BillingStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => 'Patient left']);
});

function paidBill(TestCase $test, ?Branch $branch = null): Billing
{
    $billing = Billing::factory()->create([
        'branch_id' => ($branch ?? $test->branch)->id, 'subtotal_amount' => 50000, 'amount' => 50000, 'paid_amount' => 50000,
        'payment_status' => PaymentStatus::Paid,
    ]);
    $billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, 50000, $test->cashier);
    BillingItem::factory()->create(['billing_id' => $billing->id]);
    BillingReferral::factory()->create(['billing_id' => $billing->id]);

    return $billing;
}

/**
 * Refunds `$amount` paisa in cash on the bill with a fresh idempotency key, unless the payload gives one.
 *
 * @param  array<string, mixed>  $payload
 */
function refundBill(TestCase $test, Billing $billing, int $amount, array $payload = [], ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->cashier, $test->branch)->postJson("/api/billing/invoices/{$billing->id}/refunds", [
        'idempotency_key' => (string) Str::uuid(),
        'amount' => $amount,
        'reason' => 'Order cancelled',
        ...$payload,
    ]);
}

it('pays back what an order cancel made refund due, in parts, never more than once', function () {
    $billing = paidBill($this);
    $inCharge = User::factory()->create();
    grantInBranch($inCharge, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCancel);
    signInToBranch($this, $inCharge, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/cancel", ['reason' => 'Wrong patient'])
        ->assertOk()
        ->assertJsonPath('data.refund_due_amount', 50000);

    refundBill($this, $billing, 20000, ['reason' => '  Wrong patient billed  '])->assertOk()
        ->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.refund_due_amount', 30000)
        ->assertJsonPath('data.refunded_amount', 20000)
        ->assertJsonPath('data.payments.1.kind', 'refund')
        ->assertJsonPath('data.payments.1.remarks', 'Wrong patient billed')
        ->assertJsonPath('data.payments.1.received_by.name', 'Karim Mia');

    refundBill($this, $billing, 30000)->assertOk()
        ->assertJsonPath('data.paid_amount', 0)
        ->assertJsonPath('data.refund_due_amount', 0)
        ->assertJsonPath('data.status', 'cancelled');

    refundBill($this, $billing, 1)->assertConflict()->assertJsonPath('code', 'NOTHING_TO_REFUND');

    expect(BillingPayment::query()->where('billing_id', $billing->id)->where('kind', BillingPaymentKind::Refund)->pluck('amount')->all())
        ->toBe([20000, 30000])
        ->and(AuditLog::query()->where('action', 'billing.refunded')->latest('id')->first())
        ->old_values->toBe(['paid_amount' => 30000, 'payment_status' => 'paid'])
        ->new_values->toMatchArray(['paid_amount' => 0, 'amount' => 30000, 'refund_due_amount' => 0]);
});

it('refuses more than the refund due, and a bill that owes nothing back', function () {
    refundBill($this, $this->billing, 50001)->assertUnprocessable()
        ->assertJson(['code' => 'REFUND_EXCEEDS_DUE', 'refund_due_amount' => 50000]);

    refundBill($this, paidBill($this), 1000)->assertConflict()->assertJsonPath('code', 'NOTHING_TO_REFUND');

    expect(BillingPayment::query()->where('kind', BillingPaymentKind::Refund)->count())->toBe(0);
});

it('pays back once when the same refund is submitted again', function () {
    $key = (string) Str::uuid();

    refundBill($this, $this->billing, 10000, ['idempotency_key' => $key])->assertOk();
    refundBill($this, $this->billing, 10000, ['idempotency_key' => $key])->assertOk()->assertJsonPath('data.paid_amount', 40000);

    expect(BillingPayment::query()->where('kind', BillingPaymentKind::Refund)->count())->toBe(1);
});

it('pays refunds only with sh.billing.refund', function () {
    $viewer = User::factory()->create();
    grantInBranch($viewer, $this->branch, SharedPermission::BillingView, SharedPermission::BillingRefundDueView);

    refundBill($this, $this->billing, 10000, user: $viewer)->assertForbidden();

    expect($this->billing->refresh()->paid_amount)->toBe(50000);
});

it('shows each tab of the Refunded list only with its own permission, opening the first one allowed', function () {
    $dueViewer = User::factory()->create();
    grantInBranch($dueViewer, $this->branch, SharedPermission::BillingRefundDueView);
    $doneViewer = User::factory()->create();
    grantInBranch($doneViewer, $this->branch, SharedPermission::BillingRefundDoneView);
    $refunder = User::factory()->create();
    grantInBranch($refunder, $this->branch, SharedPermission::BillingRefund);
    $list = fn (User $user, ?string $status = null) => signInToBranch($this, $user, $this->branch)
        ->getJson('/api/billing/refunds'.($status === null ? '' : "?filter[status]={$status}"));

    $list($dueViewer)->assertOk()->assertJsonPath('data.0.id', $this->billing->id);
    $list($dueViewer, 'refunded')->assertForbidden();
    $list($doneViewer)->assertOk()->assertJsonPath('meta.row_count', 0);
    $list($doneViewer, 'due')->assertForbidden();
    $list($refunder)->assertForbidden();
});

it('lists the branch\'s bills owing money back, and those refunded', function () {
    paidBill($this);
    $refunded = paidBill($this);
    $refunded->update(['status' => BillingStatus::Cancelled, 'cancelled_at' => now()->subDay()]);
    $otherBranch = paidBill($this, Branch::factory()->create());
    $otherBranch->update(['status' => BillingStatus::Cancelled]);
    refundBill($this, $refunded, 50000)->assertOk();
    $list = fn (array $query = []) => signInToBranch($this, $this->cashier, $this->branch)->getJson('/api/billing/refunds?'.http_build_query($query));

    $list()->assertOk()->assertJsonPath('meta.row_count', 1)
        ->assertJsonPath('data.0.id', $this->billing->id)
        ->assertJsonPath('data.0.refund_due_amount', 50000);

    $list(['filter' => ['status' => 'refunded']])->assertOk()->assertJsonPath('meta.row_count', 1)
        ->assertJsonPath('data.0.id', $refunded->id)
        ->assertJsonPath('data.0.refunded_amount', 50000);
});

it('prints the refund\'s receipt as the cancelled bill\'s Customer Copy, listing the refund', function () {
    $renders = new ArrayObject;
    $renderer = Mockery::mock(PdfRenderer::class);
    $renderer->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use ($renders): string {
        $renders[] = $data;

        return '%PDF-1.4';
    });
    app()->instance(PdfRenderer::class, $renderer);
    $paymentId = refundBill($this, $this->billing, 20000)->assertOk()->json('data.payments.1.id');

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$this->billing->id}/payments/{$paymentId}/print")
        ->assertOk();

    expect($renders[0]['header'])->toMatchArray(['copy_status' => 'Original Copy', 'stamp' => 'CANCELLED'])
        ->and($renders[0]['customerCopy'])->toMatchArray(['paid' => '500.00', 'refunded' => '200.00', 'refund_due' => '300.00'])
        ->and(array_column($renders[0]['customerCopy']['collections'], 'amount'))->toBe(['500.00', '-200.00']);
});
