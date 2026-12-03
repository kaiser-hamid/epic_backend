<?php

namespace Modules\Shared\Notification\Contracts;

use Modules\Shared\Notification\Data\OutgoingSms;
use Modules\Shared\Notification\Models\SmsLog;

/**
 * How every module texts: the SMS is logged as queued and sent on the `sms` queue once the current transaction
 * commits, so the caller never waits for the provider. The log row then shows whether it was sent or why it failed.
 */
interface SmsOutbox
{
    public function queue(OutgoingSms $sms): SmsLog;
}
