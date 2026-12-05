<?php

namespace Modules\Shared\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Shared\Billing\Enums\BillingSmsPurpose;
use Modules\Shared\Billing\Events\PaymentLinkOpened;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Notification\Contracts\SmsOutbox;
use Modules\Shared\Notification\Data\OutgoingSms;

/**
 * Texts an online bill's payment link to the patient, through the SMS log (sent on the `sms` queue, outcome shown in
 * the SMS log). Skipped when the bill was paid meanwhile or the patient has no phone.
 */
final class TextPaymentLinkToPatient implements ShouldQueue
{
    public string $queue = 'sms';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(private readonly SmsOutbox $smsOutbox) {}

    public function handle(PaymentLinkOpened $event): void
    {
        $billing = Billing::query()->with('patient')->find($event->billingId);
        $phone = $billing?->patient->phone;

        if ($billing === null || $phone === null || ! $billing->awaitsOnlinePayment()) {
            return;
        }

        $this->smsOutbox->queue(new OutgoingSms(
            branchId: $billing->branch_id,
            phone: $phone,
            message: sprintf(
                'Invoice %s: please pay Tk %s online at %s',
                $billing->invoice_no,
                number_format(($billing->linkAmount() - $billing->paid_amount) / 100, 2),
                $event->url,
            ),
            purpose: BillingSmsPurpose::PaymentLink,
            subject: $billing,
            subjectLabel: $billing->invoice_no,
        ));
    }
}
