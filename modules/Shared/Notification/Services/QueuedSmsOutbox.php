<?php

namespace Modules\Shared\Notification\Services;

use Illuminate\Contracts\Bus\Dispatcher;
use Modules\Shared\Notification\Contracts\SmsOutbox;
use Modules\Shared\Notification\Data\OutgoingSms;
use Modules\Shared\Notification\Enums\SmsStatus;
use Modules\Shared\Notification\Jobs\SendSms;
use Modules\Shared\Notification\Models\SmsLog;

/**
 * Logs the SMS as queued and hands it to `SendSms`, which runs once the current transaction commits.
 */
final class QueuedSmsOutbox implements SmsOutbox
{
    public function __construct(private readonly Dispatcher $bus) {}

    public function queue(OutgoingSms $sms): SmsLog
    {
        $log = SmsLog::query()->create([
            'branch_id' => $sms->branchId,
            'phone' => $sms->phone,
            'message' => $sms->message,
            'purpose' => $sms->purpose->value,
            'subject_type' => $sms->subject?->getMorphClass(),
            'subject_id' => $sms->subject?->getKey(),
            'subject_label' => $sms->subjectLabel,
            'status' => SmsStatus::Queued,
        ]);

        $this->bus->dispatch(new SendSms($log->id));

        return $log;
    }
}
