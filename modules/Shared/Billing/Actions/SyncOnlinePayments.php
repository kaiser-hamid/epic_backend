<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;
use Psr\Log\LoggerInterface;

/**
 * The minute sync: takes the payments the relay has not had confirmed (every bill paid online, whoever sent its
 * link), records each as the system (RecordGatewayPayment), then confirms the ones handled, so they are not sent
 * again. A bill already up to date (paid through Refresh, say) is confirmed as handled. Each call also lets the relay
 * settle payments stuck at the gateway.
 *
 * A bill busy with Resend Link or Refresh right now (`billing:{id}:gateway`) is left unconfirmed and comes back on
 * the next run; the run then stops, since the relay would send it first again. An invoice number LIS does not know
 * is logged and confirmed, so it never blocks the ones after it. At most `MAX_PAGES` pages per run.
 */
final class SyncOnlinePayments
{
    private const int MAX_PAGES = 10;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly RecordGatewayPayment $recordGatewayPayment,
        private readonly RecordLock $recordLock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @return array{received: int, updated: int}
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    public function handle(): array
    {
        $result = ['received' => 0, 'updated' => 0];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $updates = $this->gateway->paymentUpdates();

            if ($updates->payments === []) {
                break;
            }

            $billingIds = Billing::query()->whereIn('invoice_no', array_keys($updates->payments))->pluck('id', 'invoice_no');
            $handled = [];

            foreach ($updates->payments as $invoiceNo => $payment) {
                $result['received']++;
                $billingId = $billingIds->get($invoiceNo);

                if ($billingId === null) {
                    $this->logger->warning('The payment relay reported a payment for an invoice LIS does not have.', ['invoice_no' => $invoiceNo]);
                    $handled[] = $invoiceNo;

                    continue;
                }

                $recorded = $this->record($billingId, $payment);

                if ($recorded !== null) {
                    $handled[] = $invoiceNo;
                    $result['updated'] += (int) $recorded;
                }
            }

            if ($handled !== []) {
                $this->gateway->confirmPaymentUpdates($handled);
            }

            if (! $updates->hasMore || count($handled) < count($updates->payments)) {
                break;
            }
        }

        return $result;
    }

    /**
     * Whether the bill changed; null when it is busy and was left for the next run.
     */
    private function record(int $billingId, GatewayPayment $payment): ?bool
    {
        try {
            return $this->recordLock->run(
                "billing:{$billingId}:gateway",
                fn (): bool => $this->recordGatewayPayment->handle(null, $billingId, $payment),
            );
        } catch (RequestInProgress) {
            return null;
        }
    }
}
