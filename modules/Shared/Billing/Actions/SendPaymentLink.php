<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\PaymentLink;
use Modules\Shared\Billing\Enums\PaymentLinkStatus;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Events\PaymentLinkOpened;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Modules\Shared\Billing\Exceptions\PaymentLinkNotAllowed;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\OnlinePaymentRequestBuilder;
use Modules\Shared\Support\Contracts\RecordLock;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Registers an online bill with the payment gateway and has its link texted to the patient (PaymentLinkOpened):
 * right after the bill is saved (by the system, `$actor` null, `$unlessSent` so a link sent meanwhile is not sent
 * again) or on Resend Link. The gateway keeps one link per bill, so Resend Link texts the same link, reopened if it
 * had expired, and an expired bill waits for payment again. A link the gateway reports closed (paid, or disabled by
 * staff) is not texted.
 *
 * Only one gateway operation runs per bill at a time (`billing:{id}:gateway`), so a double click or Resend racing
 * the first send cannot text twice. The gateway is called outside the transaction; the bill is then re-read under a
 * row lock, so a payment recorded meanwhile is never overwritten.
 */
final class SendPaymentLink
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OnlinePaymentRequestBuilder $requestBuilder,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly RecordLock $recordLock,
    ) {}

    /**
     * @throws PaymentLinkNotAllowed
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     * @throws RequestInProgress
     */
    public function handle(?User $actor, Billing $billing, bool $unlessSent = false): Billing
    {
        return $this->recordLock->run(
            "billing:{$billing->id}:gateway",
            fn (): Billing => $this->send($actor, $billing->id, $unlessSent),
            seconds: 60,
        );
    }

    /**
     * @throws PaymentLinkNotAllowed
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    private function send(?User $actor, int $billingId, bool $unlessSent): Billing
    {
        $billing = Billing::query()->findOrFail($billingId);

        if ($unlessSent && $billing->gateway_reference !== null) {
            return $this->showInvoice->get($billing);
        }

        if (! $billing->awaitsOnlinePayment()) {
            throw new PaymentLinkNotAllowed;
        }

        $link = $this->gateway->requestPayment($this->requestBuilder->build($billing));

        DB::transaction(fn () => $this->record($actor, $billingId, $link));

        return $this->showInvoice->get($billing->refresh());
    }

    private function record(?User $actor, int $billingId, PaymentLink $link): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

        // Paid in full while the gateway was asked: the bill no longer needs a link.
        if (! $billing->awaitsOnlinePayment()) {
            return;
        }

        $oldValues = $billing->only(['payment_status', 'gateway_reference']);

        $billing->update([
            'gateway_reference' => $link->reference,
            'payment_status' => $billing->paid_amount > 0 ? PaymentStatus::PartiallyPaid : PaymentStatus::AwaitingPayment,
        ]);

        $this->auditLogger->record(
            AuditAction::PaymentLinkSent,
            $billing,
            oldValues: $oldValues,
            newValues: $billing->only(['payment_status', 'gateway_reference']),
            actor: $actor,
        );

        if ($link->status === PaymentLinkStatus::Active) {
            PaymentLinkOpened::dispatch($billing->id, $link->url);
        }
    }
}
