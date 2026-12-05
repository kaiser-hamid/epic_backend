<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Reject a bill's pending discount. The reason is required and kept on the bill and in the audit log.
 */
#[MapName(SnakeCaseMapper::class)]
final class RejectInvoiceDiscountData extends Data
{
    public function __construct(
        #[Min(3), Max(500)]
        public string $remark,
    ) {}
}
