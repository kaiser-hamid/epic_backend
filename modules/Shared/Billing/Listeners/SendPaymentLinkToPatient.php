<?php

namespace Modules\Shared\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Shared\Billing\Actions\ExpirePaymentLink;
use Modules\Shared\Billing\Actions\SendPaymentLink;
use Modules\Shared\Billing\Events\OnlineInvoiceIssued;
use Modules\Shared\Billing\Exceptions\PaymentLinkNotAllowed;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Support\Exceptions\RequestInProgress;
use Throwable;

/**
 * Texts a new online bill's payment link, on the `payments` queue. When Resend Link is talking to the gateway for
 * the same bill the job waits and tries again (up to `$tries` attempts in all); after `$maxExceptions` gateway
 * failures the link is marked expired, so the bill form offers Resend Link.
 */
final class SendPaymentLinkToPatient implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'payments';

    public int $tries = 6;

    public int $maxExceptions = 3;

    public int $timeout = 30;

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

        try {
            $this->sendPaymentLink->handle(null, $billing, unlessSent: true);
        } catch (RequestInProgress) {
            $this->release(30);
        } catch (PaymentLinkNotAllowed) {
            // Paid in full meanwhile.
        }
    }

    public function failed(OnlineInvoiceIssued $event, Throwable $exception): void
    {
        $billing = Billing::query()->find($event->billingId);

        if ($billing !== null) {
            $this->expirePaymentLink->handle($billing);
        }
    }
}
