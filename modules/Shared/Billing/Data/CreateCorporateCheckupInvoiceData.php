<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\AlphaNumeric;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A Corp. Pre-health Entry bill (`POST billing/corporate-checkup-invoices`): the employee (`corporate_employee_id`)
 * instead of the patient, lines, patient type, discount and payment, which the employee's record and exam group decide
 * (nothing is paid: the bill is left all due for the company). The rest is as on the general bill
 * (`CreateInvoiceData`):
 *
 * - `idempotency_key`, `invoice_no`, `referral` (Self or a doctor; no marketing staff reference), `remarks`,
 *   `test_type_details` (when the group opens a module's record).
 * - `delivery_at`: when the reports will be ready; left out, the group's delivery hours after billing.
 * - `documents`: prescription photos, optional (0 to 5), with the same rules.
 */
#[MapName(SnakeCaseMapper::class)]
final class CreateCorporateCheckupInvoiceData extends Data
{
    /**
     * @param  list<UploadedFile>  $documents
     * @param  array<string, mixed>|null  $testTypeDetails
     */
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        public int $corporateEmployeeId,
        public InvoiceReferralData $referral,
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
        return [
            'documents.*' => CreateInvoiceData::documentRules(),
            'referral.referred_by_staff_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [...CreateInvoiceData::attributes(), 'corporate_employee_id' => 'employee'];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['referral.referred_by_staff_id.prohibited' => 'A corporate checkup bill takes no marketing staff reference.'];
    }
}
