<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Actions\SendPaymentLink;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Data\PaymentLink;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Events\OnlineInvoiceIssued;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentLinkNotAllowed;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Printing\Models\PrintLog;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate, SharedPermission::BillingPrint);

    $this->gateway = Mockery::mock(PaymentGateway::class);
    app()->instance(PaymentGateway::class, $this->gateway);
});

/**
 * Posts an online bill of one 500 taka test for a new patient, all of it paid through the link, unless the payload
 * says otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function createOnlineInvoice(TestCase $test, array $payload = []): TestResponse
{
    return signInToBranch($test, $test->cashier, $test->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'payment_method' => 'online',
        'patient_type' => 'general',
        'patient' => ['name' => 'Rahim Uddin', 'age_years' => 40, 'phone' => '01711000000'],
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 50000])->id]],
        'referral' => ['doctor_id' => Doctor::factory()->create()->id],
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 50000,
        ...$payload,
    ]);
}

/**
 * A saved online bill of 500 taka waiting for its payment, in the cashier's branch.
 */
function awaitingOnlineInvoice(TestCase $test): Billing
{
    $billing = Billing::factory()->awaitingOnlinePayment()->create([
        'branch_id' => $test->branch->id, 'subtotal_amount' => 50000, 'amount' => 50000,
    ]);
    BillingItem::factory()->create(['billing_id' => $billing->id]);
    BillingReferral::factory()->create(['billing_id' => $billing->id]);

    return $billing;
}

it('saves an online bill waiting for payment and texts one payment link, even when the form is resubmitted', function () {
    $this->gateway->shouldReceive('requestPayment')->once()->andReturn(new PaymentLink('LINK-1', 'https://pay.test/LINK-1'));
    $form = [
        'idempotency_key' => (string) Str::uuid(),
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 50000])->id]],
        'referral' => ['doctor_id' => Doctor::factory()->create()->id],
        'delivery_at' => now()->toIso8601String(),
    ];

    createOnlineInvoice($this, $form)
        ->assertCreated()
        ->assertJsonPath('data.payment_method', 'online')
        ->assertJsonPath('data.payment_status', 'awaiting_payment')
        ->assertJsonPath('data.paid_amount', 0)
        ->assertJsonPath('data.online_payable_amount', 50000)
        ->assertJsonPath('data.allowed_actions', ['refresh', 'resend_link', 'cancel']);
    createOnlineInvoice($this, $form)->assertOk();

    expect(Billing::sole()->gateway_reference)->toBe('LINK-1');
});

it('refuses an online bill with nothing to pay through the link, or for a patient without a phone', function (array $payload, string $field) {
    $this->gateway->shouldNotReceive('requestPayment');

    createOnlineInvoice($this, $payload)
        ->assertUnprocessable()
        ->assertJson(['code' => 'VALIDATION_FAILED'])
        ->assertJsonValidationErrors($field);
})->with([
    'nothing to pay online' => [['paid_amount' => 0], 'paid_amount'],
    'no phone' => [['patient' => ['name' => 'Rahim Uddin', 'age_years' => 40]], 'payment_method'],
]);

it('records what the gateway received on refresh, printing only once fully paid', function () {
    $billing = awaitingOnlineInvoice($this);
    $this->gateway->shouldReceive('verifyPayment')->andReturn(
        new GatewayPayment(0, null),
        new GatewayPayment(20000, 'TRX-1'),
        new GatewayPayment(50000, 'TRX-2'),
    );
    $refresh = fn () => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/payment/refresh");
    $print = fn () => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/print");

    $refresh()->assertOk()->assertJsonPath('data.payment_status', 'awaiting_payment');
    $refresh()->assertOk()
        ->assertJsonPath('data.payment_status', 'partially_paid')
        ->assertJsonPath('data.due_amount', 30000);
    $print()->assertUnprocessable()->assertJson([
        'code' => 'ONLINE_PAYMENT_INCOMPLETE',
        'message' => '200 paid, 300 still to pay online. Online invoices print once the online payment is complete.',
    ]);

    $refresh()->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.gateway_transaction_no', 'TRX-2')
        ->assertJsonPath('data.allowed_actions', ['print', 'cancel']);
    $print()->assertOk();

    expect(PrintLog::count())->toBe(1)
        // Each amount the gateway reported is its own online payment in the ledger, summing to what is paid.
        ->and(BillingPayment::query()->orderBy('id')->get()->map->only(['kind', 'method', 'amount', 'gateway_transaction_no'])->all())
        ->toBe([
            ['kind' => BillingPaymentKind::Initial, 'method' => PaymentMethod::Online, 'amount' => 20000, 'gateway_transaction_no' => 'TRX-1'],
            ['kind' => BillingPaymentKind::Initial, 'method' => PaymentMethod::Online, 'amount' => 30000, 'gateway_transaction_no' => 'TRX-2'],
        ]);
});

it('charges only the typed amount through the link, the rest staying due once it is paid', function () {
    $this->gateway->shouldReceive('requestPayment')->once()
        ->withArgs(fn (OnlinePaymentRequest $request): bool => $request->totalAmount === 50000 && $request->payableAmount === 30000)
        ->andReturn(new PaymentLink('LINK-1', 'https://pay.test/LINK-1'));
    $billing = Billing::findOrFail(createOnlineInvoice($this, ['paid_amount' => 30000])->assertCreated()->json('data.id'));
    $this->gateway->shouldReceive('verifyPayment')->andReturn(new GatewayPayment(30000, 'TRX-1'));

    signInToBranch($this, $this->cashier, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/payment/refresh")->assertOk()
        ->assertJsonPath('data.payment_status', 'due')
        ->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.due_amount', 20000);
    signInToBranch($this, $this->cashier, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/print")->assertOk();
});

it('settles the bill with what the gateway confirmed as paid, the rest due as at the counter, even below the link amount', function () {
    $billing = awaitingOnlineInvoice($this);
    $billing->update(['online_payable_amount' => 40000]);
    $this->gateway->shouldReceive('verifyPayment')->andReturn(new GatewayPayment(30000, 'TRX-1', isPaid: true));

    signInToBranch($this, $this->cashier, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/payment/refresh")->assertOk()
        ->assertJsonPath('data.payment_status', 'due')
        ->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.online_payable_amount', 30000)
        ->assertJsonPath('data.due_amount', 20000)
        ->assertJsonPath('data.gateway_transaction_no', 'TRX-1')
        ->assertJsonPath('data.allowed_actions', ['print', 'cancel']);
    signInToBranch($this, $this->cashier, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/print")->assertOk();
});

it('resends the link of an expired online bill, but not of a paid one', function () {
    $billing = awaitingOnlineInvoice($this);
    $billing->update(['payment_status' => PaymentStatus::LinkExpired]);
    $this->gateway->shouldReceive('requestPayment')->once()->andReturn(new PaymentLink('LINK-2', 'https://pay.test/LINK-2'));
    $resend = fn () => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/payment/link");

    $resend()->assertOk()->assertJsonPath('data.payment_status', 'awaiting_payment');
    expect($billing->refresh()->gateway_reference)->toBe('LINK-2');

    $billing->update(['paid_amount' => 50000, 'payment_status' => PaymentStatus::Paid]);
    $resend()->assertUnprocessable()->assertJson(['code' => 'PAYMENT_LINK_NOT_ALLOWED']);
});

it('refuses Resend Link while the bill is already talking to the gateway', function () {
    $billing = awaitingOnlineInvoice($this);
    $this->gateway->shouldNotReceive('requestPayment');
    Cache::lock("lock:billing:{$billing->id}:gateway", 60)->get();

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/payment/link")
        ->assertConflict()
        ->assertJson(['code' => 'REQUEST_IN_PROGRESS']);
});

it('leaves the first payment link to a Resend Link already under way instead of expiring it', function () {
    $billing = awaitingOnlineInvoice($this);
    $billing->update(['gateway_reference' => null]);
    $this->gateway->shouldNotReceive('requestPayment');
    Cache::lock("lock:billing:{$billing->id}:gateway", 60)->get();

    OnlineInvoiceIssued::dispatch($billing->id);

    expect($billing->refresh()->payment_status)->toBe(PaymentStatus::AwaitingPayment);
});

it('expires the link at once when the gateway refuses a new bill, so the form offers Resend Link', function () {
    $billing = awaitingOnlineInvoice($this);
    $billing->update(['gateway_reference' => null]);
    $this->gateway->shouldReceive('requestPayment')->once()->andThrow(new PaymentGatewayRejected('INVOICE_CONFLICT'));

    OnlineInvoiceIssued::dispatch($billing->id);

    expect($billing->refresh()->payment_status)->toBe(PaymentStatus::LinkExpired);
});

it('does not reopen a bill paid while Resend Link was on its way', function () {
    $billing = awaitingOnlineInvoice($this);
    Billing::query()->whereKey($billing->id)->update(['paid_amount' => 50000, 'payment_status' => PaymentStatus::Paid]);
    $this->gateway->shouldNotReceive('requestPayment');

    expect(fn () => app(SendPaymentLink::class)->handle($this->cashier, $billing))->toThrow(PaymentLinkNotAllowed::class)
        ->and($billing->refresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('limits payment refreshes per bill, leaving the cashier\'s other bills free', function () {
    $billing = awaitingOnlineInvoice($this);
    $otherBilling = awaitingOnlineInvoice($this);
    $this->gateway->shouldReceive('verifyPayment')->andReturn(new GatewayPayment(0, null));
    $refresh = fn (Billing $bill) => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$bill->id}/payment/refresh");

    foreach (range(1, 6) as $attempt) {
        $refresh($billing)->assertOk();
    }

    $refresh($billing)->assertTooManyRequests()->assertJson(['code' => 'TOO_MANY_ATTEMPTS']);
    $refresh($otherBilling)->assertOk();
});
