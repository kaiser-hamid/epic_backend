<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The proxy exam name of one line of the bill (`id` = the bill line). Null, blank or the catalog name itself clears it.
 */
#[MapName(SnakeCaseMapper::class)]
final class InvoiceLineNameData extends Data
{
    public function __construct(
        public int $id,
        #[Max(255)]
        public ?string $proxyName,
    ) {}
}
