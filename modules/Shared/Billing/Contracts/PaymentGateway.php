<?php

namespace Modules\Shared\Billing\Contracts;

use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Data\PaymentLink;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;

/**
 * The online payment gateway, reached through the payment relay service. Faked in tests.
 */
interface PaymentGateway
{
    /**
     * Opens a payment link for the bill's due and texts it to the patient's phone. A new link replaces the
     * bill's previous one.
     *
     * @throws PaymentGatewayUnavailable
     */
    public function requestPayment(OnlinePaymentRequest $request): PaymentLink;

    /**
     * What the gateway has received for the bill so far, asked live (not a cached webhook result).
     *
     * @throws PaymentGatewayUnavailable
     */
    public function paymentStatus(OnlinePaymentRequest $request): GatewayPayment;
}
