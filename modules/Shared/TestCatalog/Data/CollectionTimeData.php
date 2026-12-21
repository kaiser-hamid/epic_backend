<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A collection time, a later draw (`POST` / `PUT catalog/collection-times[/{id}]`), all fields every time.
 * `minutes_after` the first draw (null when not fixed) only guides the phlebotomist; `sort_order` orders the
 * dropdowns. The name is unique (case ignored, `CollectionTimeAttributes`).
 */
#[MapName(SnakeCaseMapper::class)]
final class CollectionTimeData extends Data
{
    public function __construct(
        #[Max(100)]
        public string $name,
        public bool $isActive,
        #[Between(1, 10_080)]
        public ?int $minutesAfter = null,
        #[Between(0, 999)]
        public int $sortOrder = 0,
    ) {}
}
