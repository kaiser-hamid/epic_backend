<?php

namespace Modules\Shared\Notification\Jobs;

use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Enums\SmsStatus;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Exceptions\SmsRejected;
use Modules\Shared\Notification\Models\SmsLog;
use Throwable;

/**
 * Sends one logged SMS on the `sms` queue and records the outcome on its log row: `sent` with the provider's
 * reference, or `failed` with why. A refusal (invalid number, no balance…) fails it at once. A provider outage is
 * noted on the row, which stays `queued` while the job retries, and fails it after the last try. A row no longer
 * queued (sent by an earlier try) is left alone.
 */
final class SendSms implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $smsLogId)
    {
        $this->onQueue('sms');
    }

    /**
     * @throws SmsProviderUnavailable
     */
    public function handle(SmsSender $sender): void
    {
        $log = SmsLog::query()->find($this->smsLogId);

        if ($log === null || $log->status !== SmsStatus::Queued) {
            return;
        }

        $log->increment('attempts');

        try {
            $receipt = $sender->send($log->phone, $log->message);
        } catch (SmsRejected $rejected) {
            $log->update([
                'status' => SmsStatus::Failed,
                'error_code' => $rejected->providerCode,
                'error_message' => $rejected->getMessage(),
                'failed_at' => now(),
            ]);

            return;
        } catch (SmsProviderUnavailable $unavailable) {
            $log->update(['error_code' => $unavailable->errorCode(), 'error_message' => $unavailable->getMessage()]);

            throw $unavailable;
        }

        $log->update([
            'status' => SmsStatus::Sent,
            'provider' => $receipt->provider,
            'provider_reference' => $receipt->reference,
            'error_code' => null,
            'error_message' => null,
            'sent_at' => now(),
        ]);
    }

    /**
     * Out of tries (the provider stayed unavailable) or an unexpected error: the SMS was not sent.
     */
    public function failed(?Throwable $exception): void
    {
        $log = SmsLog::query()->find($this->smsLogId);

        if ($log === null || $log->status !== SmsStatus::Queued) {
            return;
        }

        $log->update([
            'status' => SmsStatus::Failed,
            'error_code' => $log->error_code ?? 'SEND_FAILED',
            'error_message' => $log->error_message ?? $exception?->getMessage(),
            'failed_at' => now(),
        ]);
    }
}
