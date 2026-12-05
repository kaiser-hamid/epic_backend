<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PaymentLinkStatus;

/**
 * What the gateway has received for a bill, in paisa, with its transaction number once anything arrived, and where
 * its payment link stands. `inProgress` is true while the patient is at the checkout or the gateway is still
 * confirming a payment, so an expired link may yet turn out paid. `isPaid` is the gateway's final word that the link
 * is paid: what it received settles the online part of the bill, whatever the link amount was.
 */
final readonly class GatewayPayment
{
    public function __construct(
        public int $paidAmount,
        public ?string $transactionNo,
        public PaymentLinkStatus $linkStatus = PaymentLinkStatus::Active,
        public bool $inProgress = false,
        public bool $isPaid = false,
    ) {}
}
