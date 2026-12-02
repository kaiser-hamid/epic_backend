<?php

namespace Modules\Shared\Billing\Contracts;

use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Data\PaymentLink;
use Modules\Shared\Billing\Data\PaymentUpdates;
use Modules\Shared\Billing\Exceptions\OnlinePaymentAlreadyReceived;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;

/**
 * The online payment gateway, reached through the payment relay service (EPRS). The relay hosts the patient's
 * payment page; LIS texts its link. Faked in tests.
 *
 * Every method throws `PaymentGatewayUnavailable` when the relay does not answer (try again later),
 * `OnlinePaymentInProgress` while the patient is paying, and `PaymentGatewayRejected` when the relay refuses the
 * request (a configuration or payload bug: retrying does not help).
 */
interface PaymentGateway
{
    /**
     * Registers the bill with the relay and returns its payment link. Safe to repeat with the same bill: the same
     * link comes back, reopened for another day if it had expired.
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    public function requestPayment(OnlinePaymentRequest $request): PaymentLink;

    /**
     * What the bill has received, after the relay asked the gateway live about every open payment (Refresh).
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    public function verifyPayment(string $invoiceNo): GatewayPayment;

    /**
     * Closes the bill's payment link for good, so the patient can no longer pay online (the bill was cancelled). A
     * bill the relay does not know has nothing to close. Safe to repeat.
     *
     * @throws OnlinePaymentAlreadyReceived when the patient already paid it
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress while the patient is at the checkout
     */
    public function disablePaymentLink(string $invoiceNo): void;

    /**
     * The bills paid at the gateway that LIS has not confirmed yet (a page of them, oldest first). The relay also
     * settles stuck payments with the gateway on each call. They come back on every call until confirmed.
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    public function paymentUpdates(): PaymentUpdates;

    /**
     * LIS recorded these bills' payments: the relay stops reporting them. Safe to repeat.
     *
     * @param  list<string>  $invoiceNos
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    public function confirmPaymentUpdates(array $invoiceNos): void;
}
