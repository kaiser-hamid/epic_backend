<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\HealthPackageGender;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A health package form (`POST` / `PUT billing/health-packages[/{id}]`), all fields every time. The rules across
 * fields are checked by `HealthPackageComposition`.
 *
 * - `gender`: who the package is for (men, women or both).
 * - `items`: the exams, then the needles and containers Add Vacuette gave for them (exactly those).
 * - `package_price`: what the patient pays for the package, integer paisa in whole taka; at most the items' total at
 *   today's rates.
 * - `delivery_hours`: a package bill's reports are ready this many hours after billing.
 * - `idempotency_key` (create only, required there): one UUID per Add form.
 */
#[MapName(SnakeCaseMapper::class)]
final class HealthPackageData extends Data
{
    /**
     * @param  list<HealthPackageItemData>  $items
     */
    public function __construct(
        #[Max(150)]
        public string $name,
        public HealthPackageGender $gender,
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
     * `distinct` has to be declared on the wildcard: laravel-data expands collection rules per index.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['regex:/\S/'],
            'package_price' => ['multiple_of:100'],
            'items.*.test_item_id' => ['distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['package_price.multiple_of' => 'The package price must be in whole taka.'];
    }
}
