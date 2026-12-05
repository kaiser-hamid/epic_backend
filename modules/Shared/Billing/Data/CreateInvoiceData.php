<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PatientTypeField;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Patient\Data\RegisterPatientData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\AlphaNumeric;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Attributes\Validation\RequiredWithout;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * A counter bill: a returning patient (`patient_id`) or a new one registered on the bill (`patient`), the
 * billed tests, the referral, the patient type with its fields and at most one of its discount policies. Totals
 * are computed server-side.
 *
 * - `idempotency_key`: one UUID per form; resubmitting it returns the bill already saved instead of a second one.
 * - `invoice_no`: the vendor's number while both billing systems run; when blank the branch's next number is used.
 * - `hn_card_no`, `discount_reference_code`, `corporate_patient_id`, `discount_employee_id`, `discount_doctor_id`:
 *   required by the patient types that use them (`PatientType::fields()`), refused otherwise.
 * - `test_type_details`: fields owned by the modules that open a record from the bill (a Blood Bank process item
 *   needs `care_type`); validated by those modules, refused when filled on a bill no module opens a record
 *   from (an empty object is ignored).
 * - `items.*.delivery_status`: `normal` (default) or `urgent`, exam lines only; urgent lines need the matching
 *   urgent delivery item (D001, D002, D010) on the bill.
 * - `delivery_at`: when the reports will be ready, printed on the bill; today or later. Left out, it is the
 *   earliest exam line's delivery time; required when no line has one.
 * - `paid_amount`: paisa the patient pays now, at most the payable the server computes (all of it when the patient
 *   type allows no due). The counter's "Given" and "Change" are only a convenience on the form and are not sent.
 * - `payment_method`: `cash` (default) or `online`. An online bill takes nothing at the counter (`paid_amount`
 *   0) and needs the patient's phone, where its payment link is texted.
 *
 * Conditionally required properties have no default value: laravel-data skips every rule of a defaulted
 * property that is missing from the payload.
 */
#[MapName(SnakeCaseMapper::class)]
final class CreateInvoiceData extends Data
{
    /**
     * @param  list<InvoiceItemData>  $items
     * @param  array<string, mixed>|null  $testTypeDetails
     */
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[DataCollectionOf(InvoiceItemData::class), Min(1)]
        public array $items,
        public InvoiceReferralData $referral,
        #[RequiredWithout('patient'), Prohibits('patient'), Exists('sh_patient_master', 'id', withoutTrashed: true)]
        public ?int $patientId,
        #[RequiredWithout('patient_id')]
        public ?RegisterPatientData $patient,
        public PatientType $patientType,
        public ?string $hnCardNo,
        public ?string $discountReferenceCode,
        public ?string $corporatePatientId,
        public ?int $discountEmployeeId,
        public ?int $discountDoctorId,
        #[Min(0)]
        public int $paidAmount,
        public PaymentMethod $paymentMethod = PaymentMethod::Cash,
        #[AfterOrEqual('today')]
        public ?CarbonImmutable $deliveryAt = null,
        public ?int $discountPolicyId = null,
        #[AlphaNumeric, Max(30)]
        public ?string $invoiceNo = null,
        #[ArrayType]
        public ?array $testTypeDetails = null,
    ) {}

    /**
     * `distinct` has to be declared on the wildcard: laravel-data expands collection rules per index.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            'items.*.test_item_id' => ['distinct'],
            ...PatientTypeFieldRules::for($context->payload['patient_type'] ?? null),
        ];
    }

    /**
     * The patient type's fields as `sh_billing` columns; those the type does not use are null. The discount
     * reference goes in as given; `CreateInvoice` replaces it with the listed one and its name.
     *
     * @return array<string, string|int|null>
     */
    public function patientTypeFields(): array
    {
        $fields = [];

        foreach (PatientTypeField::cases() as $field) {
            $fields[$field->value] = match ($field) {
                PatientTypeField::HnCardNo => $this->hnCardNo,
                PatientTypeField::DiscountReference => $this->discountReferenceCode,
                PatientTypeField::CorporatePatientId => $this->corporatePatientId,
                PatientTypeField::DiscountEmployee => $this->discountEmployeeId,
                PatientTypeField::DiscountDoctor => $this->discountDoctorId,
            };
        }

        return $fields;
    }
}
