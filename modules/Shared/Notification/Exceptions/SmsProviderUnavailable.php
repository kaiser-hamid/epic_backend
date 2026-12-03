<?php

namespace Modules\Shared\Notification\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The SMS provider did not answer, or failed on its side. Passes with time: the send is retried.
 */
final class SmsProviderUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('The SMS provider is not reachable right now. Try again in a moment.');
    }

    public function errorCode(): string
    {
        return 'SMS_PROVIDER_UNAVAILABLE';
    }

    public function status(): int
    {
        return 503;
    }
}
