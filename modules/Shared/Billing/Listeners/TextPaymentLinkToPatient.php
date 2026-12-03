<?php

namespace Modules\Shared\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Shared\Billing\Events\PaymentLinkOpened;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Exceptions\SmsRejected;

/**
 * Texts an online bill's payment link to the patient, on the `sms` queue. Skipped when the bill was paid meanwhile
 * or the patient has no phone. A provider outage is retried; a refused SMS (bad number, no balance) fails the job
 * at once, since trying again cannot help.
 */
final class TextPaymentLinkToPatient implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'sms';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(private readonly SmsSender $smsSender) {}

    public function handle(PaymentLinkOpened $event): void
    {
        $billing = Billing::query()->with('patient')->find($event->billingId);
        $phone = $billing?->patient->phone;

        if ($billing === null || $phone === null || ! $billing->awaitsOnlinePayment()) {
            return;
        }

        try {
            $this->smsSender->send($phone, sprintf(
                'Invoice %s: please pay Tk %s online at %s',
                $billing->invoice_no,
                number_format($billing->dueAmount() / 100, 2),
                $event->url,
            ));
        } catch (SmsRejected $rejected) {
            $this->fail($rejected);
        }
    }
}
