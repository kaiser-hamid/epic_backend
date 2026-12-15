<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Patient\Data\RegisterPatientData;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\AlphaNumeric;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\ProhibitedUnless;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Attributes\Validation\RequiredIf;
use Spatie\LaravelData\Attributes\Validation\RequiredWithout;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A Health Package Entry bill (`POST billing/health-package-invoices`): the package (`health_package_id`) instead of
 * lines, patient type and discount, which the package decides. The rest is as on the general bill
 * (`CreateInvoiceData`):
 *
 * - `idempotency_key`, `invoice_no`, the patient (`patient_id` or `patient`), `referral` (its `referred_by_staff_id`
 *   is the marketing staff who sold the package, optional), `paid_amount`, `payment_method` with its
 *   `payment_provider` and `transaction_id`, `remarks`, `test_type_details` (when the package opens a module's record).
 * - `delivery_at`: when the reports will be ready; left out, the package's delivery hours after billing.
 * - `documents`: prescription photos, optional here (0 to 5), with the same rules.
 *
 * Conditionally required properties have no default value: laravel-data skips every rule of a defaulted
 * property that is missing from the payload.
 */
#[MapName(SnakeCaseMapper::class)]
final class CreateHealthPackageInvoiceData extends Data
{
    /**
     * @param  list<UploadedFile>  $documents
     * @param  array<string, mixed>|null  $testTypeDetails
     */
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[Exists('sh_health_packages', 'id', withoutTrashed: true)]
        public int $healthPackageId,
        public InvoiceReferralData $referral,
        #[RequiredWithout('patient'), Prohibits('patient'), Exists('sh_patient_master', 'id', withoutTrashed: true)]
        public ?int $patientId,
        #[RequiredWithout('patient_id')]
        public ?RegisterPatientData $patient,
        #[Min(0)]
        public int $paidAmount,
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value)]
        public ?PaymentProvider $paymentProvider,
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value), Max(100)]
        public ?string $transactionId,
        public PaymentMethod $paymentMethod = PaymentMethod::Cash,
        #[AfterOrEqual('today')]
        public ?CarbonImmutable $deliveryAt = null,
        #[ArrayType, Max(CreateInvoiceData::MAX_DOCUMENTS)]
        public array $documents = [],
        #[Max(1_000)]
        public ?string $remarks = null,
        #[AlphaNumeric, Max(30)]
        public ?string $invoiceNo = null,
        #[ArrayType]
        public ?array $testTypeDetails = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return ['documents.*' => CreateInvoiceData::documentRules()];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return CreateInvoiceData::attributes();
    }
}
