<?php

namespace Modules\Shared\Billing\Data;

/**
 * A payment link the gateway opened and texted to the patient. `reference` identifies it at the gateway.
 */
final readonly class PaymentLink
{
    public function __construct(
        public string $reference,
        public string $url,
    ) {}
}
