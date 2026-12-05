<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The code typed on the bill for a discount policy with a list (`GET billing/discount-members/lookup`).
 */
#[MapName(SnakeCaseMapper::class)]
final class LookupDiscountMemberData extends Data
{
    public function __construct(
        public int $discountPolicyId,
        #[Max(30)]
        public string $code,
    ) {}
}
