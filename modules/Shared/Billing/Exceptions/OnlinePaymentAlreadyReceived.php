<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The gateway refused to close a bill's payment link because the patient already paid it online.
 */
final class OnlinePaymentAlreadyReceived extends DomainException
{
    public function __construct()
    {
        parent::__construct('The patient already paid this invoice online.');
    }

    public function errorCode(): string
    {
        return 'ONLINE_PAYMENT_ALREADY_RECEIVED';
    }

    public function status(): int
    {
        return 409;
    }
}
