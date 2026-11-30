<?php

namespace Modules\Shared\Billing\Data;

/**
 * What the payment gateway needs to know about a bill. Money is integer paisa: `amount` is the bill's payable
 * and `dueAmount` what is still to be paid. `gatewayReference` is the bill's current link, null before one
 * was opened.
 */
final readonly class OnlinePaymentRequest
{
    public function __construct(
        public int $billingId,
        public string $invoiceNo,
        public int $amount,
        public int $dueAmount,
        public ?string $phone,
        public ?string $gatewayReference,
    ) {}
}
