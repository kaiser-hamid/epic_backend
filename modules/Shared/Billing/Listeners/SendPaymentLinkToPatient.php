<?php

namespace Modules\Shared\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Shared\Billing\Actions\ExpirePaymentLink;
use Modules\Shared\Billing\Actions\SendPaymentLink;
use Modules\Shared\Billing\Events\OnlineInvoiceIssued;
use Modules\Shared\Billing\Models\Billing;
use Throwable;

/**
 * Texts a new online bill's payment link. When every try fails the link is marked expired, so the bill form
 * offers Resend Link.
 */
final class SendPaymentLinkToPatient implements ShouldQueue
{
    public string $queue = 'default';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        private readonly SendPaymentLink $sendPaymentLink,
        private readonly ExpirePaymentLink $expirePaymentLink,
    ) {}

    public function handle(OnlineInvoiceIssued $event): void
    {
        $billing = Billing::query()->find($event->billingId);

        // A link was sent meanwhile (Resend Link), or the bill no longer waits for money.
        if ($billing === null || $billing->gateway_reference !== null || ! $billing->awaitsOnlinePayment()) {
            return;
        }

        $this->sendPaymentLink->handle(null, $billing);
    }

    public function failed(OnlineInvoiceIssued $event, Throwable $exception): void
    {
        $billing = Billing::query()->find($event->billingId);

        if ($billing !== null) {
            $this->expirePaymentLink->handle($billing);
        }
    }
}
