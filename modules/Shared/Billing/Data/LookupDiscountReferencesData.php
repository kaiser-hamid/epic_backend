<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A code or name typed on the bill for a discount policy with a reference (`GET billing/discount-references/lookup`).
 */
#[MapName(SnakeCaseMapper::class)]
final class LookupDiscountReferencesData extends Data
{
    public function __construct(
        public int $discountPolicyId,
        #[Max(150)]
        public string $search,
    ) {}
}
