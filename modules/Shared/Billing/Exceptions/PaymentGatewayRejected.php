<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The payment relay refused the request (bad signature or configuration, a payload it rejects, a bill it holds with
 * different content). A bug or a configuration error: trying again does not help, IT has to look. `gatewayCode`
 * is the relay's own error code.
 */
final class PaymentGatewayRejected extends DomainException
{
    public function __construct(public readonly string $gatewayCode)
    {
        parent::__construct('The payment gateway refused this invoice. Please report it to IT.');
    }

    public function errorCode(): string
    {
        return 'PAYMENT_GATEWAY_REJECTED';
    }

    public function status(): int
    {
        return 502;
    }

    /**
     * @return array{gateway_code: string}
     */
    public function context(): array
    {
        return ['gateway_code' => $this->gatewayCode];
    }
}
