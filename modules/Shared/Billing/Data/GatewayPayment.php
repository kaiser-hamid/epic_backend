<?php

namespace Modules\Shared\Billing\Data;

/**
 * What the gateway has received for a bill, in paisa, with its transaction number once anything arrived.
 */
final readonly class GatewayPayment
{
    public function __construct(
        public int $paidAmount,
        public ?string $transactionNo,
    ) {}
}
