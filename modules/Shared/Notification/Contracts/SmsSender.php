<?php

namespace Modules\Shared\Notification\Contracts;

/**
 * Texts a message to a phone. Behind a contract so the SMS provider can be swapped; faked in tests.
 */
interface SmsSender
{
    public function send(string $phone, string $message): void;
}
