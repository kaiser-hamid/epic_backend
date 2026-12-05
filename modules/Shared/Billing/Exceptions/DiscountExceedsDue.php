<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * An approved discount may grow by at most the bill's due: the payable never drops below what was paid or is charged
 * on the payment link (no refunds), and the discount never past the lines it covers. `max_amount` is the largest
 * discount allowed, in paisa.
 */
final class DiscountExceedsDue extends DomainException
{
    public function __construct(private readonly int $maxAmount)
    {
        parent::__construct(sprintf('The discount can be at most %s tk on this invoice.', number_format($maxAmount / 100, 2)));
    }

    public function errorCode(): string
    {
        return 'DISCOUNT_EXCEEDS_DUE';
    }

    /**
     * @return array{max_amount: int}
     */
    public function context(): array
    {
        return ['max_amount' => $this->maxAmount];
    }
}
