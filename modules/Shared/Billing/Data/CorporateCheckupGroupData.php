<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A corporate checkup exam group form (`POST` / `PUT billing/corporate-checkups/{company}/groups[/{id}]`), all fields
 * every time, composed like a health package (`HealthPackageComposition::checkLines()`):
 *
 * - `name`: unique within the company.
 * - `items`: the exams, then the needles and containers Add Vacuette gave for them (exactly those).
 * - `package_price`: what a checkup bill of the group charges (all due for the company), integer paisa in whole taka;
 *   at most the items' total at today's rates.
 * - `delivery_hours`: a checkup bill's reports are ready this many hours after billing.
 * - `idempotency_key` (create only, required there): one UUID per Add form.
 */
#[MapName(SnakeCaseMapper::class)]
final class CorporateCheckupGroupData extends Data
{
    /**
     * @param  list<HealthPackageItemData>  $items
     */
    public function __construct(
        #[Max(150)]
        public string $name,
        #[DataCollectionOf(HealthPackageItemData::class), Min(1), Max(100)]
        public array $items,
        #[Between(100, 100_000_000)]
        public int $packagePrice,
        #[Between(1, 720)]
        public int $deliveryHours,
        public bool $isActive,
        #[Uuid]
        public ?string $idempotencyKey = null,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return HealthPackageData::rules();
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['package_price.multiple_of' => 'The price must be in whole taka.'];
    }
}
