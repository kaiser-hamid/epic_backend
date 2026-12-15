<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Enums\PaymentLinkStatus;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Services\EprsRequestSigner;
use Modules\Shared\Billing\Services\OnlinePaymentRequestBuilder;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;
use Tests\TestCase;

beforeEach(function () {
    config(['services.eprs.base_url' => 'http://eprs.test', 'services.eprs.shared_secret' => 'test-secret']);
    Http::preventStrayRequests();

    $this->branch = Branch::factory()->create(['name' => 'Dhanmondi']);
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);
});

/**
 * The reference's example bill: two discounted lines for Rahim Uddin (born 1992-06-01), billed 2026-12-02 10:15,
 * 200 taka of its 1,050 paid.
 */
function eprsBill(TestCase $test): Billing
{
    $patient = PatientMaster::factory()->create([
        'patient_no' => 'P-000981', 'name' => 'Rahim Uddin', 'date_of_birth' => '1992-06-01',
        'gender' => Gender::Male, 'phone' => '01712345678',
    ]);
    $billing = Billing::factory()->create([
        'invoice_no' => 'INV-2026-000123', 'branch_id' => $test->branch->id, 'patient_master_id' => $patient->id,
        'billed_at' => '2026-12-02 10:15:00', 'subtotal_amount' => 140000, 'discount_amount' => 35000, 'amount' => 105000,
        'paid_amount' => 20000, 'payment_status' => 'due',
    ]);
    BillingItem::factory()->create([
        'billing_id' => $billing->id,
        'test_item_id' => TestItem::factory()->create(['code' => 'HB01', 'name' => 'Complete Blood Count (CBC)', 'department_name' => 'Haematology'])->id,
        'rate' => 80000, 'quantity' => 1, 'amount' => 80000, 'discount_amount' => 20000, 'net_amount' => 60000,
    ]);
    BillingItem::factory()->create([
        'billing_id' => $billing->id,
        'test_item_id' => TestItem::factory()->create(['code' => 'XR02', 'name' => 'X-Ray Chest P/A View', 'department_name' => 'X-Ray'])->id,
        'rate' => 30000, 'quantity' => 2, 'amount' => 60000, 'discount_amount' => 15000, 'net_amount' => 45000,
    ]);
    BillingReferral::factory()->create(['billing_id' => $billing->id, 'doctor_id' => Doctor::factory()->create(['name' => 'Dr. A. Karim'])->id]);
    BillingDiscount::query()->create([
        'billing_id' => $billing->id, 'discount_policy_id' => DiscountPolicy::factory()->create()->id,
        'name' => 'General Patient 25%', 'rates' => [], 'amount' => 35000,
    ]);

    return $billing;
}

/**
 * An EPRS status answer for a 500 taka bill, unpaid with an open link unless overridden.
 *
 * @param  array<string, mixed>  $overrides
 * @return array{data: array<string, mixed>}
 */
function eprsStatus(string $invoiceNo, array $overrides = []): array
{
    return ['data' => [
        'invoice_no' => $invoiceNo, 'payment_status' => 'unpaid', 'link_status' => 'active', 'link_disabled_reason' => null,
        'link_expires_at' => '2026-12-03T10:15:02+06:00', 'total_amount' => 50000, 'paid_amount' => 0,
        'remaining_amount' => 50000, 'gateway' => null, 'gateway_trx_id' => null, 'paid_at' => null, 'attempts' => [],
        ...$overrides,
    ]];
}

it('registers the bill with EPRS in a signed request, charging its due, and returns the link', function () {
    $this->freezeTime();
    $billing = eprsBill($this);
    $url = 'http://eprs.test/i/9b2f6c1e-4d3a-4f8b-a1c2-7e5d9f0b3a64';
    Http::fake(['eprs.test/api/v1/invoices' => Http::response(['data' => [
        'id' => '9b2f6c1e-4d3a-4f8b-a1c2-7e5d9f0b3a64', 'invoice_no' => 'INV-2026-000123', 'payment_url' => $url,
        'link_status' => 'active', 'link_disabled_reason' => null, 'link_expires_at' => '2026-12-03T10:15:02+06:00',
        'payment_status' => 'unpaid',
    ]], 201)]);

    $link = app(PaymentGateway::class)->requestPayment(app(OnlinePaymentRequestBuilder::class)->build($billing));

    expect($link)
        ->reference->toBe('9b2f6c1e-4d3a-4f8b-a1c2-7e5d9f0b3a64')
        ->url->toBe($url)
        ->status->toBe(PaymentLinkStatus::Active);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'http://eprs.test/api/v1/invoices'
        && $request->header('Content-Type') === ['application/json']
        && $request->header(EprsRequestSigner::TIMESTAMP_HEADER) === [(string) now()->getTimestamp()]
        && $request->header(EprsRequestSigner::SIGNATURE_HEADER) === [
            (new EprsRequestSigner('test-secret'))->sign('POST', '/api/v1/invoices', now()->getTimestamp(), $request->body()),
        ]
        && $request->data() === [
            'invoice_no' => 'INV-2026-000123',
            'lis_invoice_id' => $billing->id,
            'billed_at' => '2026-12-02T10:15:00+06:00',
            'branch_name' => 'Dhanmondi',
            'patient' => ['patient_no' => 'P-000981', 'name' => 'Rahim Uddin', 'age_label' => '34Y', 'gender' => 'male', 'phone' => '01712345678'],
            'referred_by' => 'Dr. A. Karim',
            'items' => [
                ['line_no' => 1, 'code' => 'HB01', 'name' => 'Complete Blood Count (CBC)', 'department_name' => 'Haematology',
                    'rate' => 80000, 'quantity' => 1, 'amount' => 80000, 'discount_amount' => 20000, 'net_amount' => 60000],
                ['line_no' => 2, 'code' => 'XR02', 'name' => 'X-Ray Chest P/A View', 'department_name' => 'X-Ray',
                    'rate' => 30000, 'quantity' => 2, 'amount' => 60000, 'discount_amount' => 15000, 'net_amount' => 45000],
            ],
            'subtotal_amount' => 140000,
            'discount_amount' => 35000,
            'discount_label' => 'General Patient 25%',
            'rounding_amount' => 0,
            'total_amount' => 105000,
            'payable_amount' => 85000,
            'discount_pending_approval' => false,
        ]);
});

it('sends EPRS the same bill again, even after the patient had a birthday', function () {
    $this->travelTo(now()->parse('2026-12-02 10:20:00'));
    $billing = eprsBill($this);
    Http::fake(['eprs.test/api/v1/invoices' => Http::response(['data' => [
        'id' => 'UUID-1', 'payment_url' => 'http://eprs.test/i/UUID-1', 'link_status' => 'active',
    ]])]);
    $gateway = app(PaymentGateway::class);
    $gateway->requestPayment(app(OnlinePaymentRequestBuilder::class)->build($billing));
    $this->travelTo(now()->parse('2027-06-02 10:20:00'));

    $gateway->requestPayment(app(OnlinePaymentRequestBuilder::class)->build($billing->refresh()));

    [[$first], [$resent]] = Http::recorded()->all();
    expect($resent->body())->toBe($first->body());
});

it('reads what EPRS reports for a bill', function (int $httpStatus, array $answer, array $expected) {
    Http::fake(['eprs.test/api/v1/invoices/INV-1/verify' => Http::response(
        $httpStatus === 404 ? ['message' => 'Not found.', 'code' => 'INVOICE_NOT_FOUND'] : eprsStatus('INV-1', $answer),
        $httpStatus,
    )]);

    $payment = app(PaymentGateway::class)->verifyPayment('INV-1');

    expect([$payment->paidAmount, $payment->transactionNo, $payment->linkStatus, $payment->inProgress, $payment->isPaid])
        ->toBe($expected);
})->with([
    'paid' => [200, ['payment_status' => 'paid', 'link_status' => 'disabled', 'paid_amount' => 50000, 'gateway_trx_id' => 'FAKETRX1'], [50000, 'FAKETRX1', PaymentLinkStatus::Disabled, false, true]],
    'patient at the checkout' => [200, ['payment_status' => 'payment_initiated'], [0, null, PaymentLinkStatus::Active, true, false]],
    'link expired unpaid' => [200, ['link_status' => 'expired'], [0, null, PaymentLinkStatus::Expired, false, false]],
    'bill unknown to EPRS' => [404, [], [0, null, PaymentLinkStatus::Unregistered, false, false]],
]);

it('tells a passing EPRS failure from a refusal', function (Closure $answer, string $exception) {
    Http::fake(['eprs.test/api/v1/invoices/INV-1/verify' => $answer]);

    expect(fn () => app(PaymentGateway::class)->verifyPayment('INV-1'))->toThrow($exception);
})->with([
    'no answer' => [fn () => Http::failedConnection(), PaymentGatewayUnavailable::class],
    'gateway down' => [fn () => Http::response(['message' => 'Down.', 'code' => 'GATEWAY_UNAVAILABLE'], 503), PaymentGatewayUnavailable::class],
    'rate limited' => [fn () => Http::response(['message' => 'Slow down.', 'code' => 'TOO_MANY_REQUESTS'], 429), PaymentGatewayUnavailable::class],
    'patient paying' => [fn () => Http::response(['message' => 'Busy.', 'code' => 'PAYMENT_IN_PROGRESS'], 409), OnlinePaymentInProgress::class],
    'bad signature' => [fn () => Http::response(['message' => 'Invalid.', 'code' => 'INVALID_SIGNATURE'], 401), PaymentGatewayRejected::class],
]);

it('leaves the payments EPRS reports unconfirmed, as nothing records them yet', function () {
    Http::fake(['eprs.test/api/v1/invoices/payment-updates' => Http::response([
        'data' => [eprsStatus('INV-1', ['payment_status' => 'paid', 'link_status' => 'disabled', 'paid_amount' => 50000])['data']],
        'meta' => ['has_more' => false],
    ])]);

    $this->artisan('billing:sync-online-payments')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/confirm'));
});

it('saves a bill without ever calling EPRS', function () {
    Http::fake();

    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'payment_method' => 'other',
        'payment_provider' => 'bkash',
        'transaction_id' => 'BK123456',
        'patient_type' => 'general',
        'patient' => ['name' => 'Rahim Uddin', 'age_years' => 40, 'phone' => '01711000000'],
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 50000])->id]],
        'referral' => ['doctor_id' => Doctor::factory()->create()->id],
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 50000,
    ])->assertCreated()->assertJsonPath('data.payment_status', 'paid');

    Http::assertNothingSent();
});
