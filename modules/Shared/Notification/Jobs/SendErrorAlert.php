<?php

namespace Modules\Shared\Notification\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Shared\Notification\Contracts\ErrorAlertSender;
use Modules\Shared\Notification\Data\ErrorAlert;
use Modules\Shared\Notification\Exceptions\ErrorAlertNotSent;
use Psr\Log\LoggerInterface;

/**
 * Posts one error alert to Slack on the `default` queue. It is queued at once, not after commit: the error that
 * rolled a transaction back is the one to report. When Slack does not take it, the job tries again itself instead
 * of failing, because a failed job is logged as an error and would raise another alert. After the last try it
 * leaves a warning in the log (below the alert level).
 */
final class SendErrorAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds before the second and third tries.
     *
     * @var list<int>
     */
    private const array RETRY_DELAYS = [10, 60];

    public function __construct(public readonly ErrorAlert $alert)
    {
        $this->onQueue('default');
        $this->beforeCommit();
    }

    public function handle(ErrorAlertSender $sender, LoggerInterface $logger): void
    {
        try {
            $sender->send($this->alert);
        } catch (ErrorAlertNotSent $notSent) {
            if ($this->attempts() < $this->tries) {
                $this->release(self::RETRY_DELAYS[$this->attempts() - 1] ?? 60);

                return;
            }

            $logger->warning('An error alert could not be posted to Slack.', [
                'reason' => $notSent->getMessage(),
                'alert' => $this->alert->message,
            ]);
        }
    }
}
