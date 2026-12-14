<?php

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView, SharedPermission::BillingPrint);
});

/**
 * A paid bill with a lab test (CBC) and an X-Ray, with the renderer keeping what each render was given.
 *
 * @return array{0: Billing, 1: Department, 2: ArrayObject<int, array<string, mixed>>}
 */
function billWithLabAndXRay(Branch $branch): array
{
    $renders = new ArrayObject;
    $renderer = Mockery::mock(PdfRenderer::class);
    $renderer->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use ($renders): string {
        $renders[] = $data;

        return '%PDF-1.4';
    });
    app()->instance(PdfRenderer::class, $renderer);

    $xRay = Department::factory()->imaging()->create(['name' => 'X-Ray']);
    $billing = Billing::factory()->create([
        'branch_id' => $branch->id, 'subtotal_amount' => 150000, 'amount' => 150000, 'paid_amount' => 150000,
        'payment_status' => PaymentStatus::Paid,
    ]);
    BillingReferral::factory()->create(['billing_id' => $billing->id]);
    BillingItem::factory()->create([
        'billing_id' => $billing->id, 'amount' => 50000,
        'test_item_id' => TestItem::factory()->create(['code' => 'L001', 'name' => 'CBC'])->id,
    ]);
    BillingItem::factory()->create([
        'billing_id' => $billing->id, 'amount' => 100000,
        'test_item_id' => TestItem::factory()->create(['code' => 'X001', 'name' => 'Chest PA', 'department_id' => $xRay->id])->id,
    ]);

    return [$billing, $xRay, $renders];
}

it('lists the bill\'s copies and prints only the ones chosen', function () {
    [$billing, $xRay, $renders] = billWithLabAndXRay($this->branch);
    $client = signInToBranch($this, $this->cashier, $this->branch);

    $client->getJson("/api/billing/invoices/{$billing->id}/copies")
        ->assertOk()
        ->assertJsonPath('data.0.key', 'customer')
        ->assertJsonPath('data.1.key', 'lab')
        ->assertJsonPath('data.1.tests', ['L001 CBC'])
        ->assertJsonPath('data.2.key', "department:{$xRay->id}")
        ->assertJsonPath('data.2.department', 'X-Ray')
        ->assertJsonPath('data.2.tests', ['X001 Chest PA']);

    $client->postJson("/api/billing/invoices/{$billing->id}/print", ['copies' => ["department:{$xRay->id}"]])->assertOk();
    $client->getJson("/api/billing/invoices/{$billing->id}/preview?copies[]=customer&copies[]=lab")->assertOk();

    expect($renders[0]['customerCopy'])->toBeNull()
        ->and(array_column($renders[0]['copies'], 'department'))->toBe(['X-Ray'])
        ->and($renders[1]['customerCopy'])->not->toBeNull()
        ->and(array_column($renders[1]['copies'], 'title'))->toBe(['Lab Copy']);

    $client->postJson("/api/billing/invoices/{$billing->id}/print", ['copies' => ['department:999999'], 'reprint_reason' => 'Lost'])
        ->assertUnprocessable()->assertJsonValidationErrors('copies');
});

it('shows the bill page with its payments and history for the reprints', function () {
    [$billing] = billWithLabAndXRay($this->branch);
    $billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, 150000, $this->cashier);

    signInToBranch($this, $this->cashier, $this->branch)
        ->getJson("/api/billing/invoices/{$billing->id}")
        ->assertOk()
        ->assertJsonPath('data.payments.0.kind', BillingPaymentKind::Initial->value)
        ->assertJsonPath('data.changes', []);
});

it('filters the list to bills with a due or a refund due', function () {
    $make = fn (array $attributes) => Billing::factory()->create(['branch_id' => $this->branch->id, ...$attributes]);
    $due = $make(['amount' => 100000, 'paid_amount' => 40000]);
    $make(['amount' => 100000, 'paid_amount' => 100000]);
    $overpaid = $make(['amount' => 60000, 'paid_amount' => 100000]);
    $cancelled = $make(['amount' => 100000, 'paid_amount' => 30000, 'status' => BillingStatus::Cancelled]);
    $list = fn (string $filter) => signInToBranch($this, $this->cashier, $this->branch)
        ->getJson("/api/billing/invoices?{$filter}")->assertOk()->json('data.*.id');

    expect($list('filter[has_due]=1'))->toBe([$due->id])
        ->and($list('filter[has_refund_due]=1'))->toEqualCanonicalizing([$overpaid->id, $cancelled->id]);
});
