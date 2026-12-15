<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One exam, needle or container of a health package form, a catalog item (an active package needs it active, see
 * `HealthPackageComposition`).
 */
#[MapName(SnakeCaseMapper::class)]
final class HealthPackageItemData extends Data
{
    public function __construct(
        #[Exists('sh_test_items', 'id', withoutTrashed: true)]
        public int $testItemId,
        #[Between(1, 99)]
        public int $quantity = 1,
    ) {}
}
