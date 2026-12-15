<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Modules\Shared\Billing\Enums\PatientType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The parts of a bill that decide its money and delivery, sent while the bill is being filled in to show
 * server-computed totals, line delivery times and warnings. `delivery_at` is the bill's time the user picked, if any;
 * left out, the quote proposes the earliest exam line's. A custom policy's typed discount is `custom_discount_amount`
 * (paisa) or `custom_discount_rate_bp` (basis points), one of them; the quote returns both.
 */
#[MapName(SnakeCaseMapper::class)]
final class QuoteInvoiceData extends Data
{
    /**
     * @param  list<InvoiceItemData>  $items
     */
    public function __construct(
        #[DataCollectionOf(InvoiceItemData::class), Min(1)]
        public array $items,
        public PatientType $patientType,
        public ?int $discountPolicyId = null,
        #[AfterOrEqual('today')]
        public ?CarbonImmutable $deliveryAt = null,
        #[Min(0), Prohibits('custom_discount_rate_bp')]
        public ?int $customDiscountAmount = null,
        #[Min(0), Max(10_000)]
        public ?int $customDiscountRateBp = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'items.*.test_item_id' => ['distinct'],
            'patient_type' => [Rule::enum(PatientType::class)->only(PatientType::selectable())],
        ];
    }
}
