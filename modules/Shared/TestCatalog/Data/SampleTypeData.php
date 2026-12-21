<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A sample type (`POST` / `PUT catalog/sample-types[/{id}]`), all fields every time. Its code (`S0001`) is generated
 * on create and never changes; the name is unique (case ignored, `SampleTypeAttributes`).
 */
#[MapName(SnakeCaseMapper::class)]
final class SampleTypeData extends Data
{
    public function __construct(
        #[Max(100)]
        public string $name,
        public bool $isActive,
    ) {}
}
