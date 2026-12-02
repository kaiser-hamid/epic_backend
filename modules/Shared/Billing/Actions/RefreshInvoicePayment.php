<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Refresh Invoice: has the gateway asked live about the bill's open payments and records the answer
 * (RecordGatewayPayment). A bill not waiting for money, or whose link was never opened at the gateway, is returned
 * unchanged.
 *
 * Shares the bill's gateway lock with Resend Link (`billing:{id}:gateway`): a second click waits up to 5 seconds
 * for the first, then asks the gateway again only if the bill still waits for money.
 */
final class RefreshInvoicePayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly RecordGatewayPayment $recordGatewayPayment,
        private readonly ShowInvoice $showInvoice,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     * @throws RequestInProgress
     */
    public function handle(User $actor, Billing $billing): Billing
    {
        return $this->recordLock->run(
            "billing:{$billing->id}:gateway",
            fn (): Billing => $this->refresh($actor, $billing->id),
            seconds: 60,
            waitSeconds: 5,
        );
    }

    private function refresh(User $actor, int $billingId): Billing
    {
        $billing = Billing::query()->findOrFail($billingId);

        if ($billing->awaitsOnlinePayment() && $billing->gateway_reference !== null) {
            $this->recordGatewayPayment->handle($actor, $billingId, $this->gateway->verifyPayment($billing->invoice_no));
        }

        return $this->showInvoice->get($billing->refresh());
    }
}
