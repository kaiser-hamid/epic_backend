<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Due Collection: the cash taken at the counter (`amount`, paisa) and the payment remarks. `idempotency_key` is one
 * UUID per collection on the form; resubmitting it returns the bill without taking the money again.
 */
#[MapName(SnakeCaseMapper::class)]
final class CollectDueData extends Data
{
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[Min(1)]
        public int $amount,
        #[Max(500)]
        public ?string $remarks = null,
    ) {}
}
