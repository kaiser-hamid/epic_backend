<?php

namespace Modules\Shared\Billing\Data;

/**
 * Payments the gateway has not had confirmed by LIS yet, keyed by invoice number, oldest first. `hasMore` when more
 * are waiting after these.
 */
final readonly class PaymentUpdates
{
    /**
     * @param  array<string, GatewayPayment>  $payments
     */
    public function __construct(
        public array $payments,
        public bool $hasMore,
    ) {}
}
