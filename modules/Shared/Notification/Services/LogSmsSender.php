<?php

namespace Modules\Shared\Notification\Services;

use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Data\SmsReceipt;
use Psr\Log\LoggerInterface;

/**
 * The `log` SMS driver (local development, or no provider wanted): the message is written to the application log
 * instead of being sent. The SMS log shows its provider as `log`.
 */
final class LogSmsSender implements SmsSender
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function send(string $phone, string $message): SmsReceipt
    {
        $this->logger->info('SMS (not sent: SMS_DRIVER is log)', ['phone' => $phone, 'message' => $message]);

        return new SmsReceipt('log');
    }
}
