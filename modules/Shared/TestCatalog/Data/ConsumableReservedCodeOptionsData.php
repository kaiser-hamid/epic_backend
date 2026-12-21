<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * `?consumable_type=` (required) and `?search=` of the Add consumable form's reserved code dropdown.
 */
#[MapName(SnakeCaseMapper::class)]
final class ConsumableReservedCodeOptionsData extends Data
{
    public function __construct(
        public ConsumableType $consumableType,
        #[Max(30)]
        public ?string $search = null,
    ) {}
}
