<?php

namespace Modules\Shared\Billing\Data;

/**
 * A custom discount (Requested Discount, Known Customer / VIP) as the server resolved it from the one field the
 * cashier typed: `amount` in paisa and `rateBp` (its share of `baseAmount`, half up to the basis point; the typed
 * rate when a % was typed). `baseAmount` is the amount of the lines it may discount.
 */
final readonly class CustomDiscount
{
    public function __construct(
        public int $amount,
        public int $rateBp,
        public bool $typedAsRate,
        public int $baseAmount,
    ) {}
}
