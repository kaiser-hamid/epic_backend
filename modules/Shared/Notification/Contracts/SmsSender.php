<?php

namespace Modules\Shared\Notification\Contracts;

use Modules\Shared\Notification\Data\SmsReceipt;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Exceptions\SmsRejected;

/**
 * An SMS provider (driver), picked by `services.sms.driver`; faked in tests. Only the Notification area calls it:
 * everything else texts through `SmsOutbox`, so every SMS is logged.
 */
interface SmsSender
{
    /**
     * @throws SmsProviderUnavailable when it may pass with time (retried)
     * @throws SmsRejected when trying again cannot help
     */
    public function send(string $phone, string $message): SmsReceipt;
}
