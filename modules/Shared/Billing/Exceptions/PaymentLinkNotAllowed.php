<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A payment link was asked for a bill that is not an online bill still waiting for money.
 */
final class PaymentLinkNotAllowed extends DomainException
{
    public function __construct()
    {
        parent::__construct('Only an online invoice that is not fully paid can get a payment link.');
    }

    public function errorCode(): string
    {
        return 'PAYMENT_LINK_NOT_ALLOWED';
    }
}
