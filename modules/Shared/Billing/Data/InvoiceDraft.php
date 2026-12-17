<?php

namespace Modules\Shared\Billing\Data;

use Illuminate\Http\UploadedFile;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Patient\Data\RegisterPatientData;

/**
 * What a bill form sent that `InvoiceWriter` saves as it is, whichever form made the bill (the general bill, Health
 * Package Entry or Corp. Pre-health Entry): the patient (a returning one or one to register), the referral, the
 * payment, the remarks, the prescription photos, and `billingFields`, the form's own `sh_billing` columns (the patient type's `hn_card_no`, a
 * package bill's `health_package_id` and `health_package_name`, a corporate checkup bill's employee, company and
 * group). The money comes from the priced bill, never from here.
 */
final readonly class InvoiceDraft
{
    /**
     * @param  list<UploadedFile>  $documents
     * @param  array<string, mixed>  $billingFields
     */
    public function __construct(
        public string $idempotencyKey,
        public ?string $invoiceNo,
        public ?int $patientId,
        public ?RegisterPatientData $patient,
        public InvoiceReferralData $referral,
        public int $paidAmount,
        public PaymentMethod $paymentMethod,
        public ?PaymentProvider $paymentProvider,
        public ?string $transactionId,
        public ?string $remarks,
        public array $documents,
        public array $billingFields,
    ) {}
}
