<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Attributes\Validation\RequiredWithout;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Post Order Discount: the extra discount on top of the bill's policy, as `amount` (paisa) or `rate_bp` (basis points
 * of the bill's exams and services that may be discounted), one of them; it replaces the bill's earlier extra
 * discount (0 removes it). `reason` is required. `idempotency_key`: one UUID per form; resubmitting it returns the
 * bill without changing it again.
 *
 * Conditionally required properties have no default value: laravel-data skips every rule of a defaulted property
 * that is missing from the payload.
 */
#[MapName(SnakeCaseMapper::class)]
final class ChangeInvoiceDiscountData extends Data
{
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[RequiredWithout('rate_bp'), Min(0), Prohibits('rate_bp')]
        public ?int $amount,
        #[RequiredWithout('amount'), Min(0), Max(10_000)]
        public ?int $rateBp,
        #[Max(500)]
        public string $reason,
    ) {}
}
