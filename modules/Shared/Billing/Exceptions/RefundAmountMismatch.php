<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A refund pays back the whole refund due, so the amount sent (what the screen showed) must be exactly that; it
 * changed meanwhile otherwise. `refund_due_amount` is the refund due now, in paisa.
 */
final class RefundAmountMismatch extends DomainException
{
    public function __construct(private readonly int $refundDueAmount)
    {
        parent::__construct(sprintf('The refund due on this invoice is %s tk; search it again.', number_format($refundDueAmount / 100, 2)));
    }

    public function errorCode(): string
    {
        return 'REFUND_AMOUNT_MISMATCH';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * @return array{refund_due_amount: int}
     */
    public function context(): array
    {
        return ['refund_due_amount' => $this->refundDueAmount];
    }
}
