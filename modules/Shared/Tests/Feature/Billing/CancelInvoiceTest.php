<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\TestType;
use Tests\TestCase;

beforeEach(function () {
    config(['services.eprs.base_url' => 'http://eprs.test', 'services.eprs.shared_secret' => 'test-secret']);
    Http::preventStrayRequests();

    $this->branch = Branch::factory()->create();
    $this->supervisor = User::factory()->create(['name' => 'Nasima Akter']);
    grantInBranch($this->supervisor, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCancel);
});

/**
 * An online bill of 500 taka registered with EPRS and waiting for payment, with one ordinary line.
 */
function unpaidOnlineBill(TestCase $test): Billing
{
    $billing = Billing::factory()->awaitingOnlinePayment()->create([
        'branch_id' => $test->branch->id, 'subtotal_amount' => 50000, 'amount' => 50000,
    ]);
    BillingItem::factory()->create(['billing_id' => $billing->id, 'opens_record' => false]);

    return $billing;
}

function cancelInvoice(TestCase $test, Billing $billing, ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->supervisor, $test->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/cancel", ['reason' => 'Patient left without paying']);
}

it('cancels an unpaid online bill with its reason, closing the payment link at EPRS first', function () {
    $billing = unpaidOnlineBill($this);
    Http::fake(["eprs.test/api/v1/invoices/{$billing->invoice_no}/disable-link" => Http::response(['data' => [
        'id' => $billing->gateway_reference, 'link_status' => 'disabled', 'link_disabled_reason' => 'executive',
    ]])]);
    signInToBranch($this, $this->supervisor, $this->branch)
        ->getJson("/api/billing/invoices/{$billing->id}")
        ->assertJsonPath('data.allowed_actions', ['refresh', 'resend_link', 'cancel']);

    cancelInvoice($this, $billing)
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.allowed_actions', [])
        ->assertJsonPath('data.cancellation.reason', 'Patient left without paying')
        ->assertJsonPath('data.cancellation.cancelled_by.name', 'Nasima Akter');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === "http://eprs.test/api/v1/invoices/{$billing->invoice_no}/disable-link");
    expect(AuditLog::query()->where('action', 'billing.invoice_cancelled')->sole())
        ->actor_id->toBe($this->supervisor->id)
        ->new_values->toMatchArray(['status' => 'cancelled', 'cancellation_reason' => 'Patient left without paying']);
});

it('cancels a paid Pathology bill, no test being taken yet, making everything paid refund due', function () {
    $billing = Billing::factory()->create(['branch_id' => $this->branch->id, 'amount' => 50000, 'paid_amount' => 30000]);
    // A Pathology exam will open a case once that module exists; until then no test counts as taken.
    BillingItem::factory()->create(['billing_id' => $billing->id, 'test_type' => TestType::Lab, 'opens_record' => true]);
    Http::fake();

    cancelInvoice($this, $billing)
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.due_amount', 0)
        ->assertJsonPath('data.refund_due_amount', 30000)
        ->assertJsonPath('data.changes.0.kind', 'order_cancelled')
        ->assertJsonPath('data.changes.0.reason', 'Patient left without paying')
        ->assertJsonPath('data.changes.0.details.new', ['status' => 'cancelled', 'refund_due_amount' => 30000]);

    Http::assertNothingSent();
});

it('records the online payment EPRS already received and cancels with it as refund due', function () {
    $billing = unpaidOnlineBill($this);
    Http::fake([
        "eprs.test/api/v1/invoices/{$billing->invoice_no}/disable-link" => Http::response(['message' => 'Paid.', 'code' => 'INVOICE_ALREADY_PAID'], 409),
        "eprs.test/api/v1/invoices/{$billing->invoice_no}/verify" => Http::response(['data' => [
            'invoice_no' => $billing->invoice_no, 'payment_status' => 'paid', 'link_status' => 'disabled',
            'paid_amount' => 50000, 'gateway_trx_id' => 'FAKETRX1', 'attempts' => [],
        ]]),
    ]);

    cancelInvoice($this, $billing)
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.refund_due_amount', 50000);

    expect($billing->refresh())
        ->payment_status->toBe(PaymentStatus::Paid)
        ->gateway_transaction_no->toBe('FAKETRX1');
});

it('lets only staff granted sh.billing.cancel cancel a bill', function () {
    $billing = unpaidOnlineBill($this);
    $cashier = User::factory()->create();
    grantInBranch($cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingCreate);

    cancelInvoice($this, $billing, $cashier)->assertForbidden();

    expect($billing->refresh()->status)->toBe(BillingStatus::Active);
});
