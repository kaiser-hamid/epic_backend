<?php

namespace Modules\Shared\Billing\Data;

/**
 * A bill line as the payment page shows it. Money is integer paisa: `amount` = `rate` × `quantity` and
 * `netAmount` = `amount` − `discountAmount`.
 */
final readonly class PaymentLine
{
    public function __construct(
        public ?string $code,
        public string $name,
        public ?string $departmentName,
        public int $rate,
        public int $quantity,
        public int $amount,
        public int $discountAmount,
        public int $netAmount,
    ) {}
}
