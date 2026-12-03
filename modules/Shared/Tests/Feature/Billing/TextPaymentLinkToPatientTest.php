<?php

use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Events\PaymentLinkOpened;
use Modules\Shared\Billing\Listeners\TextPaymentLinkToPatient;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Exceptions\SmsRejected;
use Modules\Shared\Patient\Models\PatientMaster;

function unpaidOnlineBillEvent(): PaymentLinkOpened
{
    $billing = Billing::factory()->create([
        'patient_master_id' => PatientMaster::factory()->create(['phone' => '01712345678'])->id,
        'payment_method' => PaymentMethod::Online, 'payment_status' => PaymentStatus::AwaitingPayment,
        'amount' => 105000, 'paid_amount' => 0,
    ]);

    return new PaymentLinkOpened($billing->id, 'https://pay.test/i/abc');
}

it('fails the job without retrying when the SMS is refused', function () {
    $event = unpaidOnlineBillEvent();
    $this->mock(SmsSender::class)->shouldReceive('send')->once()->andThrow(new SmsRejected('417', 'Insufficient balance'));
    $listener = app(TextPaymentLinkToPatient::class)->withFakeQueueInteractions();

    $listener->handle($event);

    $listener->assertFailedWith(SmsRejected::class);
});

it('leaves a provider outage to the retries', function () {
    $event = unpaidOnlineBillEvent();
    $this->mock(SmsSender::class)->shouldReceive('send')->once()->andThrow(new SmsProviderUnavailable);

    expect(fn () => app(TextPaymentLinkToPatient::class)->handle($event))->toThrow(SmsProviderUnavailable::class);
});
