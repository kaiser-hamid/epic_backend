<?php

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPrintDocumentType;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingDiscount;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Printing\Models\PrintLog;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\DepartmentRoom;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingPrint, SharedPermission::BillingView);

    $this->billing = Billing::factory()->create([
        'branch_id' => $this->branch->id, 'subtotal_amount' => 50000, 'amount' => 50000, 'paid_amount' => 50000,
    ]);
    BillingItem::factory()->create(['billing_id' => $this->billing->id]);
    BillingReferral::factory()->create(['billing_id' => $this->billing->id]);

    $this->print = fn (array $payload = []) => signInToBranch($this, $this->cashier, $this->branch)
        ->postJson("/api/billing/invoices/{$this->billing->id}/print", $payload);
});

/**
 * Swaps the PDF renderer for one that keeps the data each render was given.
 */
function captureRenders(): ArrayObject
{
    $renders = new ArrayObject;
    $renderer = Mockery::mock(PdfRenderer::class);
    $renderer->shouldReceive('render')->andReturnUsing(function (string $view, array $data) use ($renders): string {
        $renders[] = $data;

        return '%PDF-1.4';
    });
    app()->instance(PdfRenderer::class, $renderer);

    return $renders;
}

it('prints the bill as a PDF and logs it, a reprint needing a reason', function () {
    ($this->print)()->assertOk()->assertHeader('Content-Type', 'application/pdf');

    ($this->print)()->assertUnprocessable()->assertJson(['code' => 'REPRINT_REASON_REQUIRED']);

    ($this->print)(['reprint_reason' => 'Patient lost the copy'])->assertOk();

    expect(PrintLog::where('document_type', BillingPrintDocumentType::Invoice->value)->pluck('is_reprint')->all())->toBe([false, true]);
});

it('prints the Customer Copy with prices, one Lab Copy and one Non-Lab Copy per non-lab department with its room, Original first and Duplicate after', function () {
    $renders = captureRenders();
    $this->branch->update(['lab_room_no' => '201']);
    $bloodBank = Department::factory()->bloodBank()->create(['name' => 'Blood Bank']);
    $xRay = Department::factory()->imaging()->create(['name' => 'X-Ray']);
    $haematology = Department::factory()->create(['name' => 'Haematology']);
    $hormone = Department::factory()->create(['name' => 'Hormone']);
    DepartmentRoom::create(['branch_id' => $this->branch->id, 'department_id' => $bloodBank->id, 'room_no' => '900']);
    DepartmentRoom::create(['branch_id' => Branch::factory()->create()->id, 'department_id' => $xRay->id, 'room_no' => '105']);
    $this->billing->items()->delete();
    $this->billing->update(['subtotal_amount' => 400000, 'amount' => 400000, 'paid_amount' => 300000]);
    foreach ([[$bloodBank, 100000], [$haematology, 50000], [$xRay, 70000], [$hormone, 120000], [$bloodBank, 60000]] as [$department, $amount]) {
        BillingItem::factory()->create([
            'billing_id' => $this->billing->id,
            'test_item_id' => TestItem::factory()->create(['department_id' => $department->id])->id,
            'amount' => $amount,
        ]);
    }
    BillingItem::factory()->create([
        'billing_id' => $this->billing->id,
        'test_item_id' => TestItem::factory()->urgentDelivery(1, 1)->create()->id,
        'amount' => 5000,
    ]);

    ($this->print)()->assertOk();
    ($this->print)(['reprint_reason' => 'Patient lost the copy'])->assertOk();

    [$original, $duplicate] = $renders;
    expect($original['header']['copy_status'])->toBe('Original Copy')
        ->and($duplicate['header']['copy_status'])->toBe('Duplicate Copy')
        ->and($original['header']['is_paid'])->toBeFalse()
        ->and($original['customerCopy']['items'])->toHaveCount(6)
        ->and($original['customerCopy']['items'][0]['price'])->toBe('1,000.00')
        ->and($original['customerCopy']['due'])->toBe('1,000.00')
        ->and($original['customerCopy']['in_words'])->toBe('Taka Four Thousand Only')
        ->and(array_map(fn (array $copy): array => [$copy['title'], $copy['department'], count($copy['items'])], $original['copies']))->toBe([
            ['Lab Copy', 'Pathology (Sample Collection)', 2],
            ['Non-Lab Copy', 'Blood Bank (Room no.: 900)', 2],
            ['Non-Lab Copy', 'X-Ray', 1],
        ])
        ->and($original['copies'][0]['items'][0]['price'])->toBeNull();
});

it('marks urgent lines and shows the delivery time of a line ready after the bill\'s on every copy', function () {
    $renders = captureRenders();
    $this->billing->items()->delete();
    $this->billing->update(['delivery_at' => '2026-12-05 16:00:00']);
    foreach ([
        ['CBC', 'urgent', '2026-12-05 16:00:00'],
        ['Urine Culture', 'normal', '2026-12-08 20:00:00'],
        ['ESR', 'normal', '2026-12-05 12:00:00'],
    ] as [$name, $status, $deliveryAt]) {
        BillingItem::factory()->create([
            'billing_id' => $this->billing->id,
            'test_item_id' => TestItem::factory()->create(['name' => $name])->id,
            'delivery_status' => $status,
            'delivery_at' => $deliveryAt,
        ]);
    }

    ($this->print)()->assertOk();

    $titles = ['CBC (Urgent)', 'Urine Culture (delivery time: 08/12/2026 08:00pm)', 'ESR'];
    expect(array_column($renders[0]['customerCopy']['items'], 'name'))->toBe($titles)
        ->and(array_column($renders[0]['copies'][0]['items'], 'name'))->toBe($titles);
});

it('prints the catalog name on every copy, never an exam\'s proxy name', function () {
    $renders = captureRenders();
    $this->billing->items()->sole()->update(['proxy_name' => 'Complete Blood Count']);
    $catalogName = $this->billing->items()->sole()->testItem->name;

    ($this->print)()->assertOk();

    expect(array_column($renders[0]['customerCopy']['items'], 'name'))->toBe([$catalogName])
        ->and(array_column($renders[0]['copies'][0]['items'], 'name'))->toBe([$catalogName]);
});

it('never labels the discount "Pending Approval" on the Customer Copy', function () {
    $renders = captureRenders();
    BillingDiscount::query()->create([
        'billing_id' => $this->billing->id, 'discount_policy_id' => DiscountPolicy::factory()->custom()->create()->id,
        'name' => 'Requested Discount', 'rates' => [], 'amount' => 0,
        'approval' => DiscountApproval::Requested, 'approval_status' => DiscountApprovalStatus::Pending,
    ]);

    ($this->print)()->assertOk();

    expect(view('billing::invoice', $renders[0])->render())->not->toContain('Pending Approval');
});

it('prints the bill\'s own remarks on its Remarks line', function () {
    $renders = captureRenders();
    $this->billing->update(['remarks' => 'Report by email']);

    ($this->print)()->assertOk();

    expect($renders[0]['header']['remarks'])->toBe('Report by email');
});

it('previews the bill without logging a print', function () {
    $renders = captureRenders();

    signInToBranch($this, $this->cashier, $this->branch)
        ->getJson("/api/billing/invoices/{$this->billing->id}/preview")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($renders[0]['header']['copy_status'])->toBe('Preview')
        ->and(PrintLog::count())->toBe(0);
});

it('previews only the Customer Copy to the approver who may decide the bill\'s discount', function () {
    $renders = captureRenders();
    BillingDiscount::query()->create([
        'billing_id' => $this->billing->id, 'discount_policy_id' => DiscountPolicy::factory()->custom()->create()->id,
        'name' => 'Requested Discount', 'rates' => [], 'amount' => 0,
        'approval' => DiscountApproval::Requested, 'approval_status' => DiscountApprovalStatus::Pending,
    ]);
    $approver = User::factory()->create();
    grantInBranch($approver, $this->branch, DiscountApproval::Requested->permission());
    $stranger = User::factory()->create();
    grantInBranch($stranger, $this->branch, SharedPermission::BillingCreate);
    $url = "/api/billing/invoices/{$this->billing->id}/preview/customer-copy";

    signInToBranch($this, $approver, $this->branch)->getJson($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    signInToBranch($this, $stranger, $this->branch)->getJson($url)->assertForbidden();

    expect($renders)->toHaveCount(1)
        ->and($renders[0]['copies'])->toBe([])
        ->and($renders[0]['header']['copy_status'])->toBe('Preview')
        ->and(PrintLog::count())->toBe(0);
});

it('does not print another branch\'s bill', function () {
    $this->billing->update(['branch_id' => Branch::factory()->create()->id]);

    ($this->print)()->assertForbidden();
});
