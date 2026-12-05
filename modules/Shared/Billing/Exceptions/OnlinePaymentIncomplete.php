<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * An online bill was printed before the gateway reported its link amount paid (`due_amount`: what the link still
 * charges). Once the link amount is in, the bill prints even with the rest of it due.
 */
final class OnlinePaymentIncomplete extends DomainException
{
    public function __construct(private readonly int $paidAmount, private readonly int $dueAmount)
    {
        parent::__construct(sprintf(
            '%s paid, %s still to pay online. Online invoices print once the online payment is complete.',
            self::taka($paidAmount),
            self::taka($dueAmount),
        ));
    }

    public function errorCode(): string
    {
        return 'ONLINE_PAYMENT_INCOMPLETE';
    }

    /**
     * @return array{paid_amount: int, due_amount: int}
     */
    public function context(): array
    {
        return ['paid_amount' => $this->paidAmount, 'due_amount' => $this->dueAmount];
    }

    private static function taka(int $paisa): string
    {
        return number_format($paisa / 100, $paisa % 100 === 0 ? 0 : 2);
    }
}
