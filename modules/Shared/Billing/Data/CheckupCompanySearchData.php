<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Corp. Pre-health Entry's company search (`GET billing/corporate-checkup-invoices/companies`): the typed code or name
 * (`search`; blank lists the first ones by name), or one company by `id` (to show the picked one again).
 */
#[MapName(SnakeCaseMapper::class)]
final class CheckupCompanySearchData extends Data
{
    public function __construct(
        #[Max(100)]
        public ?string $search = null,
        #[Min(1)]
        public ?int $id = null,
    ) {}
}
