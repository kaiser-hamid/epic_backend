<?php

use Illuminate\Support\Facades\Queue;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Events\PaymentLinkOpened;
use Modules\Shared\Billing\Listeners\TextPaymentLinkToPatient;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Notification\Enums\SmsStatus;
use Modules\Shared\Notification\Jobs\SendSms;
use Modules\Shared\Notification\Models\SmsLog;
use Modules\Shared\Patient\Models\PatientMaster;

it('logs the payment link SMS for the bill\'s branch and queues it', function () {
    $billing = Billing::factory()->create([
        'invoice_no' => 'INV-2026-000123',
        'patient_master_id' => PatientMaster::factory()->create(['phone' => '01712345678'])->id,
        'payment_method' => PaymentMethod::Online, 'payment_status' => PaymentStatus::AwaitingPayment,
        'amount' => 105000, 'paid_amount' => 0,
    ]);
    Queue::fake([SendSms::class]);

    app(TextPaymentLinkToPatient::class)->handle(new PaymentLinkOpened($billing->id, 'https://pay.test/i/abc'));

    $log = SmsLog::sole();
    expect($log->only(['branch_id', 'phone', 'message', 'purpose', 'subject_type', 'subject_id', 'subject_label', 'status']))->toBe([
        'branch_id' => $billing->branch_id,
        'phone' => '01712345678',
        'message' => 'Invoice INV-2026-000123: please pay Tk 1,050.00 online at https://pay.test/i/abc',
        'purpose' => 'sh.billing.payment_link',
        'subject_type' => 'sh.billing',
        'subject_id' => $billing->id,
        'subject_label' => 'INV-2026-000123',
        'status' => SmsStatus::Queued,
    ]);
    Queue::assertPushedOn('sms', SendSms::class, fn (SendSms $job): bool => $job->smsLogId === $log->id);
});
