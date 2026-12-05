<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Approve a bill's pending discount: as requested, or changed to `amount` (paisa) or `rate_bp` (basis points of the
 * lines it covers), one of them. `remark` is optional.
 */
#[MapName(SnakeCaseMapper::class)]
final class ApproveInvoiceDiscountData extends Data
{
    public function __construct(
        #[Min(0), Prohibits('rate_bp')]
        public ?int $amount = null,
        #[Min(0), Max(10_000)]
        public ?int $rateBp = null,
        #[Max(500)]
        public ?string $remark = null,
    ) {}
}
