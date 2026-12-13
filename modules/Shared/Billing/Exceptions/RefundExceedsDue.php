<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A refund may pay back at most the bill's refund due. `refund_due_amount` is that amount, in paisa.
 */
final class RefundExceedsDue extends DomainException
{
    public function __construct(private readonly int $refundDueAmount)
    {
        parent::__construct(sprintf('At most %s tk may be refunded on this invoice.', number_format($refundDueAmount / 100, 2)));
    }

    public function errorCode(): string
    {
        return 'REFUND_EXCEEDS_DUE';
    }

    /**
     * @return array{refund_due_amount: int}
     */
    public function context(): array
    {
        return ['refund_due_amount' => $this->refundDueAmount];
    }
}
