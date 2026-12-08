<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Actions\SendPaymentLink;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Services\EprsRequestSigner;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Data\SmsReceipt;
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
 * The reference's example bill: two discounted lines for Rahim Uddin (born 1992-06-01), billed 2026-12-02 10:15.
 */
function eprsBill(TestCase $test): Billing
{
    $patient = PatientMaster::factory()->create([
        'patient_no' => 'P-000981', 'name' => 'Rahim Uddin', 'date_of_birth' => '1992-06-01',
        'gender' => Gender::Male, 'phone' => '01712345678',
    ]);
    $billing = Billing::factory()->create([
        'invoice_no' => 'INV-2026-000123', 'branch_id' => $test->branch->id, 'patient_master_id' => $patient->id,
        'payment_method' => PaymentMethod::Online, 'payment_status' => PaymentStatus::AwaitingPayment,
        'billed_at' => '2026-12-02 10:15:00', 'subtotal_amount' => 140000, 'discount_amount' => 35000, 'amount' => 105000,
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
 * An online bill of 500 taka registered with EPRS, waiting for payment, in the cashier's branch.
 */
function registeredOnlineBill(TestCase $test, PaymentStatus $status = PaymentStatus::AwaitingPayment): Billing
{
    return Billing::factory()->awaitingOnlinePayment()->create([
        'branch_id' => $test->branch->id, 'subtotal_amount' => 50000, 'amount' => 50000, 'payment_status' => $status,
    ]);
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

it('registers the bill with EPRS in a signed request and texts the link it returns', function () {
    $this->freezeTime();
    $billing = eprsBill($this);
    $url = 'http://eprs.test/i/9b2f6c1e-4d3a-4f8b-a1c2-7e5d9f0b3a64';
    Http::fake(['eprs.test/api/v1/invoices' => Http::response(['data' => [
        'id' => '9b2f6c1e-4d3a-4f8b-a1c2-7e5d9f0b3a64', 'invoice_no' => 'INV-2026-000123', 'payment_url' => $url,
        'link_status' => 'active', 'link_disabled_reason' => null, 'link_expires_at' => '2026-12-03T10:15:02+06:00',
        'payment_status' => 'unpaid',
    ]], 201)]);
    $this->mock(SmsSender::class)->shouldReceive('send')->once()->with('01712345678', "Invoice INV-2026-000123: please pay Tk 1,050.00 online at {$url}")->andReturn(new SmsReceipt('sms_net_bd', '1234'));

    app(SendPaymentLink::class)->handle(null, $billing);

    expect($billing->refresh()->gateway_reference)->toBe('9b2f6c1e-4d3a-4f8b-a1c2-7e5d9f0b3a64');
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
            'payable_amount' => 105000,
            'discount_pending_approval' => false,
        ]);
});

it('sends EPRS the same bill on Resend Link, even after the patient had a birthday', function () {
    $this->travelTo(now()->parse('2026-12-02 10:20:00'));
    $billing = eprsBill($this);
    Http::fake(['eprs.test/api/v1/invoices' => Http::response(['data' => [
        'id' => 'UUID-1', 'payment_url' => 'http://eprs.test/i/UUID-1', 'link_status' => 'active',
    ]])]);
    $this->mock(SmsSender::class)->shouldReceive('send')->twice()->andReturn(new SmsReceipt('sms_net_bd'));
    app(SendPaymentLink::class)->handle(null, $billing);
    $this->travelTo(now()->parse('2027-06-02 10:20:00'));

    app(SendPaymentLink::class)->handle($this->cashier, $billing);

    [[$first], [$resent]] = Http::recorded()->all();
    expect($resent->body())->toBe($first->body());
});

it('records what EPRS reports on Refresh', function (PaymentStatus $before, int $httpStatus, array $answer, string $after) {
    $billing = registeredOnlineBill($this, $before);
    Http::fake(["eprs.test/api/v1/invoices/{$billing->invoice_no}/verify" => Http::response(
        $httpStatus === 404 ? ['message' => 'Not found.', 'code' => 'INVOICE_NOT_FOUND'] : eprsStatus($billing->invoice_no, $answer),
        $httpStatus,
    )]);

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/payment/refresh")
        ->assertOk()
        ->assertJsonPath('data.payment_status', $after);
})->with([
    'paid' => [PaymentStatus::AwaitingPayment, 200, ['payment_status' => 'paid', 'link_status' => 'disabled', 'paid_amount' => 50000, 'gateway_trx_id' => 'FAKETRX1'], 'paid'],
    'paid, less than the link amount' => [PaymentStatus::AwaitingPayment, 200, ['payment_status' => 'paid', 'link_status' => 'disabled', 'paid_amount' => 30000, 'gateway_trx_id' => 'FAKETRX1'], 'due'],
    'link reopened, patient at the checkout' => [PaymentStatus::LinkExpired, 200, ['payment_status' => 'payment_initiated'], 'awaiting_payment'],
    'link expired unpaid' => [PaymentStatus::AwaitingPayment, 200, ['link_status' => 'expired'], 'link_expired'],
    'link expired while a payment is confirming' => [PaymentStatus::AwaitingPayment, 200, ['payment_status' => 'pending', 'link_status' => 'expired'], 'awaiting_payment'],
    'bill unknown to EPRS' => [PaymentStatus::AwaitingPayment, 404, [], 'link_expired'],
]);

it('records the transaction number of a paid bill', function () {
    $billing = registeredOnlineBill($this);
    Http::fake(["eprs.test/api/v1/invoices/{$billing->invoice_no}/verify" => Http::response(eprsStatus($billing->invoice_no, [
        'payment_status' => 'paid', 'link_status' => 'disabled', 'paid_amount' => 50000, 'gateway_trx_id' => 'FAKETRX1',
    ]))]);

    signInToBranch($this, $this->cashier, $this->branch)->postJson("/api/billing/invoices/{$billing->id}/payment/refresh")->assertOk();

    expect($billing->refresh())
        ->paid_amount->toBe(50000)
        ->gateway_transaction_no->toBe('FAKETRX1');
});

it('tells a passing EPRS failure from a refusal', function (Closure $answer, string $code) {
    $billing = registeredOnlineBill($this);
    Http::fake(["eprs.test/api/v1/invoices/{$billing->invoice_no}/verify" => $answer]);

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$billing->id}/payment/refresh")
        ->assertJsonPath('code', $code);

    expect($billing->refresh()->payment_status)->toBe(PaymentStatus::AwaitingPayment);
})->with([
    'no answer' => [fn () => Http::failedConnection(), 'PAYMENT_GATEWAY_UNAVAILABLE'],
    'gateway down' => [fn () => Http::response(['message' => 'Down.', 'code' => 'GATEWAY_UNAVAILABLE'], 503), 'PAYMENT_GATEWAY_UNAVAILABLE'],
    'rate limited' => [fn () => Http::response(['message' => 'Slow down.', 'code' => 'TOO_MANY_REQUESTS'], 429), 'PAYMENT_GATEWAY_UNAVAILABLE'],
    'patient paying' => [fn () => Http::response(['message' => 'Busy.', 'code' => 'PAYMENT_IN_PROGRESS'], 409), 'ONLINE_PAYMENT_IN_PROGRESS'],
    'bad signature' => [fn () => Http::response(['message' => 'Invalid.', 'code' => 'INVALID_SIGNATURE'], 401), 'PAYMENT_GATEWAY_REJECTED'],
]);

/**
 * An EPRS answer listing paid invoices of 500 taka.
 *
 * @param  list<string>  $invoiceNos
 * @return array{data: list<array<string, mixed>>, meta: array{has_more: bool}}
 */
function eprsPaymentUpdates(array $invoiceNos, bool $hasMore = false): array
{
    return [
        'data' => array_map(fn (string $invoiceNo): array => eprsStatus($invoiceNo, [
            'payment_status' => 'paid', 'link_status' => 'disabled', 'paid_amount' => 50000, 'gateway_trx_id' => "TRX-{$invoiceNo}",
        ])['data'], $invoiceNos),
        'meta' => ['has_more' => $hasMore],
    ];
}

it('records the payments EPRS reports and confirms each one handled, page after page', function () {
    $paid = registeredOnlineBill($this);
    $paidOnRefresh = registeredOnlineBill($this);
    $paidOnRefresh->update(['paid_amount' => 50000, 'payment_status' => PaymentStatus::Paid]);
    $nextPage = registeredOnlineBill($this);
    Http::fake([
        'eprs.test/api/v1/invoices/payment-updates' => Http::sequence()
            ->push(eprsPaymentUpdates([$paid->invoice_no, $paidOnRefresh->invoice_no, 'INV-UNKNOWN'], hasMore: true))
            ->push(eprsPaymentUpdates([$nextPage->invoice_no])),
        'eprs.test/api/v1/invoices/payment-updates/confirm' => Http::response(['data' => ['confirmed' => 1]]),
    ]);

    $this->artisan('billing:sync-online-payments')->assertSuccessful();

    expect($paid->refresh())->payment_status->toBe(PaymentStatus::Paid)->gateway_transaction_no->toBe("TRX-{$paid->invoice_no}")
        ->and($nextPage->refresh()->payment_status)->toBe(PaymentStatus::Paid);
    $confirmed = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/confirm'))
        ->map(fn (array $exchange): array => $exchange[0]->data()['invoice_nos'])
        ->values()
        ->all();
    expect($confirmed)->toBe([[$paid->invoice_no, $paidOnRefresh->invoice_no, 'INV-UNKNOWN'], [$nextPage->invoice_no]]);
});

it('leaves a payment unconfirmed while its bill is busy with Refresh or Resend Link', function () {
    $busy = registeredOnlineBill($this);
    Cache::lock("lock:billing:{$busy->id}:gateway", 60)->get();
    Http::fake(['eprs.test/api/v1/invoices/payment-updates' => Http::response(eprsPaymentUpdates([$busy->invoice_no], hasMore: true))]);

    $this->artisan('billing:sync-online-payments')->assertSuccessful();

    Http::assertSentCount(1);
    expect($busy->refresh()->payment_status)->toBe(PaymentStatus::AwaitingPayment);
});

it('completes a cash bill without ever calling EPRS', function () {
    Http::fake();
    $sms = $this->mock(SmsSender::class);
    $sms->shouldNotReceive('send');

    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'payment_method' => 'cash',
        'patient_type' => 'general',
        'patient' => ['name' => 'Rahim Uddin', 'age_years' => 40, 'phone' => '01711000000'],
        'items' => [['test_item_id' => TestItem::factory()->create(['rate' => 50000])->id]],
        'referral' => ['doctor_id' => Doctor::factory()->create()->id],
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 50000,
    ])->assertCreated()->assertJsonPath('data.payment_status', 'paid');

    Http::assertNothingSent();
    expect(Billing::sole()->gateway_reference)->toBeNull();
});
