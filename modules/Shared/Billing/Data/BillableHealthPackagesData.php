<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Patient\Enums\Gender;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The Health Package Entry form's package list (`GET billing/health-package-invoices/packages`). `gender`: the
 * patient's, once known; only the packages for it are listed. Left out, every active package is.
 */
#[MapName(SnakeCaseMapper::class)]
final class BillableHealthPackagesData extends Data
{
    public function __construct(
        public ?Gender $gender = null,
    ) {}
}
