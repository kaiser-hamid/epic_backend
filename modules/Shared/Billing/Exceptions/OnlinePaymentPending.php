<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * An online bill still waits for its payment link to be paid, so its price may not change (Exam Cancel): the payment
 * gateway refuses a changed invoice.
 */
final class OnlinePaymentPending extends DomainException
{
    public function __construct()
    {
        parent::__construct('This online invoice is still waiting for its link payment, so it cannot be changed yet.');
    }

    public function errorCode(): string
    {
        return 'ONLINE_PAYMENT_PENDING';
    }

    public function status(): int
    {
        return 409;
    }
}
