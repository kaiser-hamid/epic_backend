<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Refund Only: the cash paid back at the counter (`amount`, paisa: the whole refund due the screen showed) and an
 * optional reason. `idempotency_key` is one
 * UUID per refund on the form; resubmitting it returns the bill without paying the money back again.
 */
#[MapName(SnakeCaseMapper::class)]
final class RefundInvoiceData extends Data
{
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[Min(1)]
        public int $amount,
        #[Max(500)]
        public ?string $reason = null,
    ) {}
}
