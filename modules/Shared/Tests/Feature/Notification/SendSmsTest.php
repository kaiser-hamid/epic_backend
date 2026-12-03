<?php

use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Data\SmsReceipt;
use Modules\Shared\Notification\Enums\SmsStatus;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Exceptions\SmsRejected;
use Modules\Shared\Notification\Jobs\SendSms;
use Modules\Shared\Notification\Models\SmsLog;

it('marks the SMS sent with the provider and its reference', function () {
    $this->freezeSecond();
    $log = SmsLog::factory()->create(['phone' => '01712345678', 'message' => 'Hello']);
    $this->mock(SmsSender::class)->shouldReceive('send')->once()->with('01712345678', 'Hello')->andReturn(new SmsReceipt('sms_net_bd', '98765'));

    app()->call([new SendSms($log->id), 'handle']);

    expect($log->refresh())
        ->status->toBe(SmsStatus::Sent)
        ->provider->toBe('sms_net_bd')
        ->provider_reference->toBe('98765')
        ->attempts->toBe(1)
        ->sent_at->toEqual(now());
});

it('fails the SMS at once with the reason when it is refused', function () {
    $log = SmsLog::factory()->create();
    $this->mock(SmsSender::class)->shouldReceive('send')->once()->andThrow(new SmsRejected('417', 'Insufficient balance'));

    app()->call([new SendSms($log->id), 'handle']);

    expect($log->refresh())
        ->status->toBe(SmsStatus::Failed)
        ->error_code->toBe('417')
        ->error_message->toBe('Insufficient balance')
        ->failed_at->not->toBeNull();
});

it('keeps the SMS queued for a retry while the provider is unavailable, and fails it after the last try', function () {
    $log = SmsLog::factory()->create();
    $this->mock(SmsSender::class)->shouldReceive('send')->once()->andThrow(new SmsProviderUnavailable);
    $job = new SendSms($log->id);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(SmsProviderUnavailable::class);
    expect($log->refresh())->status->toBe(SmsStatus::Queued)->error_code->toBe('SMS_PROVIDER_UNAVAILABLE');

    $job->failed(new SmsProviderUnavailable);

    expect($log->refresh())->status->toBe(SmsStatus::Failed)->error_code->toBe('SMS_PROVIDER_UNAVAILABLE');
});

it('does not send again an SMS an earlier try already sent', function () {
    $log = SmsLog::factory()->sent()->create();
    $this->mock(SmsSender::class)->shouldNotReceive('send');

    app()->call([new SendSms($log->id), 'handle']);

    expect($log->refresh()->attempts)->toBe(1);
});
