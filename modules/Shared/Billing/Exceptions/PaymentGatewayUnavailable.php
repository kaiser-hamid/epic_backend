<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The payment gateway (or the relay in front of it) did not answer, or refused the request.
 */
final class PaymentGatewayUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('The payment gateway is not reachable right now. Try again in a moment.');
    }

    public function errorCode(): string
    {
        return 'PAYMENT_GATEWAY_UNAVAILABLE';
    }

    public function status(): int
    {
        return 503;
    }
}
