<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingPrintDocumentType;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Printing\Models\PrintLog;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Tests\TestCase;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create(['name' => 'Karim Mia']);
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingPrint, SharedPermission::BillingDueCollect);

    // A 500 taka cash bill with 200 taka taken when it was saved: 300 taka due.
    $this->billing = Billing::factory()->create([
        'branch_id' => $this->branch->id, 'subtotal_amount' => 50000, 'amount' => 50000, 'paid_amount' => 20000,
        'payment_status' => PaymentStatus::Due,
    ]);
    $this->billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, 20000, $this->cashier);
    BillingItem::factory()->create(['billing_id' => $this->billing->id]);
    BillingReferral::factory()->create(['billing_id' => $this->billing->id]);
});

/**
 * Collects `$amount` paisa in cash on the bill with a fresh idempotency key, unless the payload gives one.
 *
 * @param  array<string, mixed>  $payload
 */
function collectDue(TestCase $test, Billing $billing, int $amount, array $payload = [], ?User $user = null): TestResponse
{
    return signInToBranch($test, $user ?? $test->cashier, $test->branch)->postJson("/api/billing/invoices/{$billing->id}/payments", [
        'idempotency_key' => (string) Str::uuid(),
        'amount' => $amount,
        ...$payload,
    ]);
}

it('takes the due in parts, each a payment in the ledger, until the bill is paid', function () {
    collectDue($this, $this->billing, 10000, ['remarks' => '  Paid by son  '])->assertOk()
        ->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.due_amount', 20000)
        ->assertJsonPath('data.payment_status', 'due')
        ->assertJsonPath('data.payments.1.label', 'Due Collection')
        ->assertJsonPath('data.payments.1.remarks', 'Paid by son')
        ->assertJsonPath('data.payments.1.received_by.name', 'Karim Mia');

    collectDue($this, $this->billing, 20000)->assertOk()
        ->assertJsonPath('data.paid_amount', 50000)
        ->assertJsonPath('data.due_amount', 0)
        ->assertJsonPath('data.payment_status', 'paid');

    expect(BillingPayment::query()->where('kind', BillingPaymentKind::DueCollection)->pluck('amount')->all())->toBe([10000, 20000])
        ->and(BillingPayment::query()->sum('amount'))->toBe($this->billing->refresh()->paid_amount)
        ->and(AuditLog::query()->where('action', 'billing.due_collected')->latest('id')->first())
        ->old_values->toBe(['paid_amount' => 30000, 'payment_status' => 'due'])
        ->new_values->toMatchArray(['paid_amount' => 50000, 'payment_status' => 'paid', 'amount' => 20000]);
});

it('refuses more than the due, and anything on a paid bill', function () {
    collectDue($this, $this->billing, 30001)->assertUnprocessable()
        ->assertJson(['code' => 'PAYMENT_EXCEEDS_DUE', 'due_amount' => 30000]);

    $this->billing->update(['paid_amount' => 50000, 'payment_status' => PaymentStatus::Paid]);

    collectDue($this, $this->billing, 1)->assertUnprocessable()
        ->assertJson(['code' => 'PAYMENT_EXCEEDS_DUE', 'due_amount' => 0]);

    expect(BillingPayment::query()->count())->toBe(1);
});

it('takes the due by Other Payment with its provider and transaction id, which only it takes', function () {
    collectDue($this, $this->billing, 10000, ['payment_method' => 'other'])
        ->assertUnprocessable()->assertJsonValidationErrors(['payment_provider', 'transaction_id']);
    collectDue($this, $this->billing, 10000, ['payment_provider' => 'nagad', 'transaction_id' => 'NG1'])
        ->assertUnprocessable()->assertJsonValidationErrors(['payment_provider', 'transaction_id']);

    collectDue($this, $this->billing, 10000, ['payment_method' => 'other', 'payment_provider' => 'nagad', 'transaction_id' => 'NG7Q2'])
        ->assertOk()
        ->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.payments.1.provider', 'nagad')
        ->assertJsonPath('data.payments.1.transaction_id', 'NG7Q2');

    expect(BillingPayment::query()->where('kind', BillingPaymentKind::DueCollection)->sole())
        ->method->toBe(PaymentMethod::Other)
        ->provider->toBe(PaymentProvider::Nagad)
        ->amount->toBe(10000);
});

it('takes a provider\'s transaction id once, though another provider may use the same id', function () {
    $nagad = ['payment_method' => 'other', 'payment_provider' => 'nagad', 'transaction_id' => 'TX100'];
    $key = (string) Str::uuid();

    collectDue($this, $this->billing, 5000, [...$nagad, 'idempotency_key' => $key])->assertOk();
    collectDue($this, $this->billing, 5000, [...$nagad, 'idempotency_key' => $key])->assertOk();

    $otherBill = Billing::factory()->create(['branch_id' => $this->branch->id, 'amount' => 50000, 'payment_status' => PaymentStatus::Due]);
    collectDue($this, $otherBill, 5000, $nagad)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['transaction_id' => 'This transaction ID is already used for another Nagad payment.']);

    collectDue($this, $otherBill, 5000, [...$nagad, 'payment_provider' => 'bkash'])->assertOk();

    expect(BillingPayment::query()->where('transaction_id', 'TX100')->pluck('provider')->all())
        ->toEqualCanonicalizing([PaymentProvider::Nagad, PaymentProvider::Bkash])
        ->and($otherBill->refresh()->paid_amount)->toBe(5000);
});

it('refuses a cancelled bill', function () {
    $this->billing->update(['status' => BillingStatus::Cancelled]);

    collectDue($this, $this->billing, 10000)->assertConflict()->assertJsonPath('code', 'INVOICE_CANCELLED');

    expect($this->billing->refresh()->paid_amount)->toBe(20000);
});

it('takes the money once when the same collection is submitted again', function () {
    $key = (string) Str::uuid();

    collectDue($this, $this->billing, 10000, ['idempotency_key' => $key])->assertOk();
    collectDue($this, $this->billing, 10000, ['idempotency_key' => $key])->assertOk()->assertJsonPath('data.paid_amount', 30000);

    expect(BillingPayment::query()->where('kind', BillingPaymentKind::DueCollection)->count())->toBe(1);
});

it('lets only staff granted sh.billing.due.collect in the bill\'s branch collect', function () {
    $viewer = User::factory()->create();
    grantInBranch($viewer, $this->branch, SharedPermission::BillingView);

    collectDue($this, $this->billing, 10000, user: $viewer)->assertForbidden();

    expect($this->billing->refresh()->paid_amount)->toBe(20000);
});

it('prints each collection\'s receipt as the updated Customer Copy, an original first, a duplicate after', function () {
    $renders = new ArrayObject;
    $renderer = Mockery::mock(PdfRenderer::class);
    $renderer->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use ($renders): string {
        $renders[] = $data;

        return '%PDF-1.4';
    });
    app()->instance(PdfRenderer::class, $renderer);
    $paymentId = collectDue($this, $this->billing, 30000)->assertOk()->json('data.payments.1.id');
    $print = fn (array $payload = []) => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$this->billing->id}/payments/{$paymentId}/print", $payload);

    $print()->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $print()->assertUnprocessable()->assertJsonPath('code', 'REPRINT_REASON_REQUIRED');
    $print(['reprint_reason' => 'Patient lost it'])->assertOk();

    expect($renders[0]['header']['copy_status'])->toBe('Original Copy')
        ->and($renders[0]['copies'])->toBe([])
        ->and(array_column($renders[0]['customerCopy']['collections'], 'label'))->toBe(['Initial Collection', 'Due Collection'])
        ->and(array_column($renders[0]['customerCopy']['collections'], 'amount'))->toBe(['200.00', '300.00'])
        ->and($renders[1]['header']['copy_status'])->toBe('Duplicate Copy')
        ->and(PrintLog::query()->where('document_type', BillingPrintDocumentType::PaymentCopy->value)->pluck('is_reprint')->all())->toBe([false, true]);
});

it('prints a payment only under its own bill', function () {
    $other = Billing::factory()->create(['branch_id' => $this->branch->id]);
    $paymentId = $this->billing->payments()->sole()->id;

    signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$other->id}/payments/{$paymentId}/print")
        ->assertNotFound();
});
