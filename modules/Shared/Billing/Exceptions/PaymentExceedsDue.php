<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A collection may take at most what the bill still owes (nothing on a paid bill). `due_amount` is that due, in paisa.
 */
final class PaymentExceedsDue extends DomainException
{
    public function __construct(private readonly int $dueAmount)
    {
        parent::__construct(sprintf('At most %s tk is due on this invoice.', number_format($dueAmount / 100, 2)));
    }

    public function errorCode(): string
    {
        return 'PAYMENT_EXCEEDS_DUE';
    }

    /**
     * @return array{due_amount: int}
     */
    public function context(): array
    {
        return ['due_amount' => $this->dueAmount];
    }
}
