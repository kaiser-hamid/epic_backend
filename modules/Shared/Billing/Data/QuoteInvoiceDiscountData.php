<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Attributes\Validation\RequiredWithout;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A Post Order Discount quote: the extra discount on top of the bill's policy, as `amount` (paisa) or `rate_bp` (basis
 * points of the bill's exams and services that may be discounted), one of them. Nothing is saved.
 *
 * Conditionally required properties have no default value: laravel-data skips every rule of a defaulted property
 * that is missing from the payload.
 */
#[MapName(SnakeCaseMapper::class)]
final class QuoteInvoiceDiscountData extends Data
{
    public function __construct(
        #[RequiredWithout('rate_bp'), Min(0), Prohibits('rate_bp')]
        public ?int $amount,
        #[RequiredWithout('amount'), Min(0), Max(10_000)]
        public ?int $rateBp,
    ) {}
}
