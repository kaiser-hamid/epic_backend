<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Psr\Log\LoggerInterface;

/**
 * The minute sync with the payment relay (EPRS), kept for online due payments, which will record what the relay
 * reports here. Bills are no longer paid online when saved, so nothing records a payment yet: each call still lets the
 * relay settle payments stuck at the gateway, and any payment it reports is logged and left unconfirmed, so the relay
 * keeps it until it can be recorded.
 */
final class SyncOnlinePayments
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @return array{received: int}
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    public function handle(): array
    {
        $updates = $this->gateway->paymentUpdates();

        foreach (array_keys($updates->payments) as $invoiceNo) {
            $this->logger->warning('The payment relay reported a payment LIS does not record yet; left unconfirmed.', ['invoice_no' => $invoiceNo]);
        }

        return ['received' => count($updates->payments)];
    }
}
