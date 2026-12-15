<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The health package form as it is now (`POST billing/health-packages/quote`), for its live totals at today's rates.
 * The price may still be blank.
 */
#[MapName(SnakeCaseMapper::class)]
final class QuoteHealthPackageData extends Data
{
    /**
     * @param  list<HealthPackageItemData>  $items
     */
    public function __construct(
        #[DataCollectionOf(HealthPackageItemData::class), Min(1), Max(100)]
        public array $items,
        #[Min(0)]
        public ?int $packagePrice = null,
    ) {}
}
