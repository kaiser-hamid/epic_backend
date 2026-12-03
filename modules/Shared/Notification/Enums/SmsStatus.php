<?php

namespace Modules\Shared\Notification\Enums;

/**
 * Where a logged SMS stands.
 *
 * - `Queued`: waiting for the `sms` queue, or for a retry after the provider was unavailable.
 * - `Sent`: the provider accepted it (`provider_reference` is its id there).
 * - `Failed`: refused (invalid number, no balance…) or still unavailable after the last try; `error_code` says why.
 */
enum SmsStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
