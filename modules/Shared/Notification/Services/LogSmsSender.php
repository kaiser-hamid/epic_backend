<?php

namespace Modules\Shared\Notification\Services;

use Modules\Shared\Notification\Contracts\SmsSender;
use Psr\Log\LoggerInterface;

/**
 * Stand-in until an SMS provider is chosen: the message is written to the application log instead of being sent.
 */
final class LogSmsSender implements SmsSender
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function send(string $phone, string $message): void
    {
        $this->logger->info('SMS (not sent: no SMS provider yet)', ['phone' => $phone, 'message' => $message]);
    }
}
