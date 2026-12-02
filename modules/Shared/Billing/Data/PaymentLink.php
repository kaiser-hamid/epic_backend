<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PaymentLinkStatus;

/**
 * A bill's payment link at the gateway. `reference` identifies it there; `url` is what the patient is texted, only
 * while `status` is `Active` (a paid or disabled link is not texted).
 */
final readonly class PaymentLink
{
    public function __construct(
        public string $reference,
        public string $url,
        public PaymentLinkStatus $status = PaymentLinkStatus::Active,
    ) {}
}
