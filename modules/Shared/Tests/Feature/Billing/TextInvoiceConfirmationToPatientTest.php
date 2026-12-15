<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Notification\Enums\SmsStatus;
use Modules\Shared\Notification\Jobs\SendSms;
use Modules\Shared\Notification\Models\SmsLog;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingCreate);
    Queue::fake([SendSms::class]);
});

it('texts the patient one confirmation of the saved bill, even when the form is resubmitted', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
    $patient = PatientMaster::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01712345678']);
    $form = [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'patient_id' => $patient->id,
        'items' => [['test_item_id' => TestItem::factory()->discountPercent(0)->create(['rate' => 150000])->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => '2026-12-15T19:00:00+06:00',
        'paid_amount' => 150000,
    ];

    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices', $form)->assertCreated();
    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices', [...$form, 'documents' => [billDocument()]])->assertOk();

    $billing = Billing::sole();
    $log = SmsLog::sole();
    expect($log->only(['branch_id', 'phone', 'message', 'purpose', 'subject_type', 'subject_id', 'subject_label', 'status']))->toBe([
        'branch_id' => $this->branch->id,
        'phone' => '01712345678',
        'message' => "Dear Rahim Uddin, your bill {$billing->invoice_no} is confirmed. Patient ID: {$patient->patient_no}. Amount: Tk 1,500. Report delivery: 15 Dec 2026, 07:00 PM.",
        'purpose' => 'sh.billing.invoice_confirmation',
        'subject_type' => 'sh.billing',
        'subject_id' => $billing->id,
        'subject_label' => $billing->invoice_no,
        'status' => SmsStatus::Queued,
    ]);
    Queue::assertPushedOn('sms', SendSms::class, fn (SendSms $job): bool => $job->smsLogId === $log->id);
});

it('texts nothing when the patient has no phone', function () {
    signInToBranch($this, $this->cashier, $this->branch)->postJson('/api/billing/invoices', [
        'idempotency_key' => (string) Str::uuid(),
        'documents' => [billDocument()],
        'patient_type' => 'general',
        'patient' => ['name' => 'Karim', 'age_years' => 30],
        'items' => [['test_item_id' => TestItem::factory()->create()->id]],
        'referral' => ['is_self_referral' => true],
        'delivery_at' => now()->toIso8601String(),
        'paid_amount' => 0,
    ])->assertCreated();

    expect(SmsLog::count())->toBe(0);
});
