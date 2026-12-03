<?php

namespace Modules\Shared\Notification\Services;

use Modules\Shared\Notification\Contracts\SmsSender;
use Psr\Log\LoggerInterface;

/**
 * The `log` SMS driver (local development, or no provider wanted): the message is written to the application log
 * instead of being sent.
 */
final class LogSmsSender implements SmsSender
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function send(string $phone, string $message): void
    {
        $this->logger->info('SMS (not sent: SMS_DRIVER is log)', ['phone' => $phone, 'message' => $message]);
    }
}
