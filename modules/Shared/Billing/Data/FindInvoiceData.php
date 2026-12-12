<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * `?invoice_no=` typed or scanned on a post-order form (Order Update and the forms after it).
 */
#[MapName(SnakeCaseMapper::class)]
final class FindInvoiceData extends Data
{
    public function __construct(
        #[Max(30)]
        public string $invoiceNo,
    ) {}
}
