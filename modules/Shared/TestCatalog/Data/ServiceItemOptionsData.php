<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * `?search=` of the Vacuette & Needle tab's service item search: part of a tube's or needle's code or name.
 */
#[MapName(SnakeCaseMapper::class)]
final class ServiceItemOptionsData extends Data
{
    public function __construct(
        #[Max(100)]
        public string $search,
    ) {}
}
