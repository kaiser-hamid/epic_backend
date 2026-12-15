<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Patient\Data\RegisterPatientData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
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
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * A counter bill: a returning patient (`patient_id`) or a new one registered on the bill (`patient`), the
 * billed tests, the referral, the patient type with its fields and at most one of its discount policies. Totals
 * are computed server-side.
 *
 * - `idempotency_key`: one UUID per form; resubmitting it returns the bill already saved instead of a second one.
 * - `invoice_no`: the vendor's number while both billing systems run; when blank the branch's next number is used.
 * - `hn_card_no`: required by the patient types that use it (`PatientType::fields()`), refused otherwise.
 * - `discount_reference_id`: the record the discount is given for, of the policy's `DiscountReferenceType` (a staff
 *   account or an entry of a Config > Marketing list), required when the policy has one and refused otherwise; checked by
 *   `CreateInvoice`.
 * - `custom_discount_amount` (paisa) or `custom_discount_rate_bp` (basis points): the discount typed for a custom
 *   policy (Requested Discount), one of them; refused for other policies.
 * - `test_type_details`: fields owned by the modules that open a record from the bill (a Blood Bank process item
 *   needs `care_type`); validated by those modules, refused when filled on a bill no module opens a record
 *   from (an empty object is ignored).
 * - `items.*.delivery_status`: `normal` (default) or `urgent`, exam lines only; urgent lines need the matching
 *   urgent delivery item (DC050, DC100, DC150) on the bill.
 * - `delivery_at`: when the reports will be ready, printed on the bill; today or later. Left out, it is the
 *   earliest exam line's delivery time; required when no line has one.
 * - `paid_amount`: paisa the patient pays now, at most the payable the server computes (all of it when the patient
 *   type allows no due); the rest is due. The counter's "Given" and "Change" are only a convenience on the form and
 *   are not sent.
 * - `payment_method`: `cash` (default) or `other` (Other Payment: bKash, card, ...), which must pay more than 0 and
 *   needs `payment_provider` (`PaymentProvider`) and the provider's `transaction_id`; both are refused on cash.
 * - `remarks`: any note about the bill.
 * - `documents`: the photos of the prescription taken with Capture Prescription, in the order taken; 1 to 5. Each
 *   is read from its content: a JPEG, PNG or WebP image (by content type and by name), up to 5 MB, between
 *   300 × 300 and 8000 × 8000 pixels (an unreadable image has no size and fails too). The form therefore posts the
 *   bill as `multipart/form-data` (Laravel bracket notation, booleans as `1` / `0`), which validates and maps
 *   exactly like the JSON body.
 *
 * Conditionally required properties have no default value: laravel-data skips every rule of a defaulted
 * property that is missing from the payload.
 */
#[MapName(SnakeCaseMapper::class)]
final class CreateInvoiceData extends Data
{
    /** The most prescription photos one bill takes. */
    public const int MAX_DOCUMENTS = 5;

    /** Largest photo in kilobytes (5 MB). */
    private const int MAX_DOCUMENT_KB = 5_120;

    private const int MIN_DOCUMENT_SIDE = 300;

    /** Far above any camera frame; stops an image that would take too much memory to read. */
    private const int MAX_DOCUMENT_SIDE = 8_000;

    /**
     * @param  list<InvoiceItemData>  $items
     * @param  list<UploadedFile>  $documents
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
        #[Min(0)]
        public int $paidAmount,
        #[ArrayType, Min(1), Max(self::MAX_DOCUMENTS)]
        public array $documents,
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value)]
        public ?PaymentProvider $paymentProvider,
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value), Max(100)]
        public ?string $transactionId,
        public PaymentMethod $paymentMethod = PaymentMethod::Cash,
        #[AfterOrEqual('today')]
        public ?CarbonImmutable $deliveryAt = null,
        public ?int $discountPolicyId = null,
        #[Min(1)]
        public ?int $discountReferenceId = null,
        #[Min(0), Prohibits('custom_discount_rate_bp')]
        public ?int $customDiscountAmount = null,
        #[Min(0), Max(10_000)]
        public ?int $customDiscountRateBp = null,
        #[Max(1_000)]
        public ?string $remarks = null,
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
            // Health Package bills are made by the Health Package Entry form only.
            'patient_type' => [Rule::enum(PatientType::class)->only(PatientType::selectable())],
            'documents.*' => self::documentRules(),
            ...PatientTypeFieldRules::for($context->payload['patient_type'] ?? null),
        ];
    }

    /**
     * The rules of one prescription photo, for every bill form that takes them.
     *
     * @return list<mixed>
     */
    public static function documentRules(): array
    {
        return [
            'required',
            File::image()
                ->types(['jpg', 'jpeg', 'png', 'webp', 'image/jpeg', 'image/png', 'image/webp'])
                ->extensions(['jpg', 'jpeg', 'png', 'webp'])
                ->max(self::MAX_DOCUMENT_KB)
                ->dimensions(Rule::dimensions()
                    ->minWidth(self::MIN_DOCUMENT_SIDE)
                    ->minHeight(self::MIN_DOCUMENT_SIDE)
                    ->maxWidth(self::MAX_DOCUMENT_SIDE)
                    ->maxHeight(self::MAX_DOCUMENT_SIDE)),
        ];
    }

    /**
     * Names the photos in error messages ("The photo field must be an image.") instead of `documents.1`.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'documents' => 'prescription photos',
            'documents.*' => 'photo',
        ];
    }

    /**
     * The patient type's fields as `sh_billing` columns; null when the type does not use them.
     *
     * @return array<string, string|null>
     */
    public function patientTypeFields(): array
    {
        return ['hn_card_no' => $this->hnCardNo];
    }
}
