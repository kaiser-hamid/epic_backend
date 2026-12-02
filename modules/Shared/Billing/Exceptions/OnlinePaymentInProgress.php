<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The patient is paying the bill right now (or the relay is busy with it), so its payment cannot be changed or
 * checked this moment. Trying again shortly works.
 */
final class OnlinePaymentInProgress extends DomainException
{
    public function __construct()
    {
        parent::__construct('The patient is paying this invoice right now. Try again in a moment.');
    }

    public function errorCode(): string
    {
        return 'ONLINE_PAYMENT_IN_PROGRESS';
    }

    public function status(): int
    {
        return 409;
    }
}
