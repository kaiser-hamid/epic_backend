<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * Order Update: what may change on an issued bill without touching its price, patient or referring doctors. Only
 * the fields sent are changed (null clears remarks and the staff reference).
 *
 * - `referred_by_staff_id`: the marketing staff member who brought the patient (as on the bill form).
 * - `items`: proxy exam names of the bill's lines, only the lines being changed.
 * - `reason`: optional, kept in the bill's history.
 */
#[MapName(SnakeCaseMapper::class)]
final class UpdateInvoiceData extends Data
{
    /**
     * @param  Optional|list<InvoiceLineNameData>  $items
     */
    public function __construct(
        #[Max(1000)]
        public Optional|string|null $remarks,
        #[Exists('users', 'id')]
        public Optional|int|null $referredByStaffId,
        #[DataCollectionOf(InvoiceLineNameData::class)]
        public Optional|array $items,
        #[Max(500)]
        public ?string $reason = null,
    ) {}

    /**
     * `distinct` has to be declared on the wildcard: laravel-data expands collection rules per index.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            'items.*.id' => ['distinct'],
        ];
    }
}
