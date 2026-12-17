<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Corp. Pre-health Entry's employee search (`GET billing/corporate-checkup-invoices/employees`): the picked company
 * (`corporate_id`) and the typed name (`search`, also matched against the employee ID and phone; blank lists the first
 * ones by name).
 */
#[MapName(SnakeCaseMapper::class)]
final class CheckupEmployeeSearchData extends Data
{
    public function __construct(
        public int $corporateId,
        #[Max(100)]
        public ?string $search = null,
    ) {}
}
