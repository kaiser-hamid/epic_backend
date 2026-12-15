<?php

namespace Modules\Shared\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Shared\Billing\Enums\BillingSmsPurpose;
use Modules\Shared\Billing\Events\InvoiceIssued;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Notification\Contracts\SmsOutbox;
use Modules\Shared\Notification\Data\OutgoingSms;

/**
 * Texts the patient that their bill was saved: the invoice no, their patient ID and name, the payable and when the
 * reports will be delivered. Queued through the SMS log (sent on the `sms` queue, outcome shown in the SMS log).
 * Skipped when the patient has no phone.
 */
final class TextInvoiceConfirmationToPatient implements ShouldQueue
{
    public string $queue = 'sms';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(private readonly SmsOutbox $smsOutbox) {}

    public function handle(InvoiceIssued $event): void
    {
        $billing = Billing::query()->with('patient')->find($event->billingId);
        $patient = $billing?->patient;

        if ($billing === null || blank($patient?->phone)) {
            return;
        }

        $this->smsOutbox->queue(new OutgoingSms(
            branchId: $billing->branch_id,
            phone: $patient->phone,
            message: sprintf(
                'Dear %s, your bill %s is confirmed. Patient ID: %s. Amount: Tk %s. Report delivery: %s.',
                $patient->name,
                $billing->invoice_no,
                $patient->patient_no,
                number_format($billing->amount / 100),
                $billing->delivery_at?->format('d M Y, h:i A') ?? '-',
            ),
            purpose: BillingSmsPurpose::InvoiceConfirmation,
            subject: $billing,
            subjectLabel: $billing->invoice_no,
        ));
    }
}
