<?php

namespace Modules\Shared\Notification\Data;

/**
 * A provider's acceptance of one SMS: which provider took it (the `services.sms.driver` name, e.g. `sms_net_bd`, or
 * `log` when nothing was really sent) and its id there, if it gives one (sms.net.bd's `request_id`).
 */
final readonly class SmsReceipt
{
    public function __construct(
        public string $provider,
        public ?string $reference = null,
    ) {}
}
