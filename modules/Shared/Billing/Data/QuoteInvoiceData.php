<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PatientType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The parts of a bill that decide its money, sent while the bill is being filled in to show server-computed totals.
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
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'items.*.test_item_id' => ['distinct'],
        ];
    }
}
